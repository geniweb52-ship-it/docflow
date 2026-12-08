<?php

use App\Modules\Archives\Models\Loan;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Notifications\IntegrityAlert;
use App\Modules\Organization\Models\Service;
use App\Modules\Retention\Models\RetentionRule;
use Database\Seeders\DemoDocumentSeeder;
use Database\Seeders\DemoLocationSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoLocationSeeder::class);
    $this->seed(DemoDocumentSeeder::class);
});

/** Prêt sorti dont l'échéance est passée (ou non). */
function outstandingLoan(string $requesterId, bool $overdue, string $reference): Loan
{
    $box = makeBox();

    return Loan::query()->create([
        'reference' => $reference, 'box_id' => $box->id, 'requester_id' => $requesterId, 'reason' => 'Audit annuel', 'status' => Loan::OUT,
        'requested_at' => now()->subDays(20), 'out_at' => now()->subDays(19), 'due_at' => $overdue ? now()->subDay() : now()->addDays(5),
    ]);
}

/** Document déposé par l'API puis sorti de quarantaine. */
function storedDocument(): Document
{
    $id = signIn(makeUser(['agent']))->post('/api/v1/documents', [
        'title' => 'Contrat de fourniture',
        'document_type_id' => DocumentType::query()->where('code', 'CTR')->value('id'),
        'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'confidentiality' => 'interne',
        'date' => '2026-03-02',
        'metadata' => ['cocontractant' => 'Bois du Sahel', 'date_signature' => '2026-03-01'],
        'file' => UploadedFile::fake()->createWithContent('contrat.pdf', "%PDF-1.4\ncontrat\n"),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

    return Document::query()->with('currentVersion')->findOrFail($id);
}

it('relance chaque jour les emprunteurs en retard, une seule fois par prêt', function () {
    $late = makeUser(['agent']);
    $onTime = makeUser(['agent']);
    outstandingLoan($late->id, true, 'PRT-2026-0101');
    outstandingLoan($onTime->id, false, 'PRT-2026-0102');

    $this->artisan('loans:remind-overdue')->assertSuccessful();
    $this->artisan('loans:remind-overdue')->assertSuccessful();

    expect($late->notifications()->count())->toBe(1)
        ->and($late->notifications()->first()->data['title'])->toBe('Prêt PRT-2026-0101 en retard')
        ->and($onTime->notifications()->count())->toBe(0)
        ->and(AuditEvent::query()->where('action', 'loan.remind')->where('actor_label', 'systeme')->count())->toBe(1);
});

it('détecte un fichier altéré, le journalise et prévient une seule fois les responsables', function () {
    $document = storedDocument();
    $manager = makeUser(['responsable_archives'], mfa: true);
    $outsider = makeUser(['responsable_archives'], service: 'RH', mfa: true);

    $this->artisan('documents:verify-integrity')->assertSuccessful();
    expect($document->currentVersion->fresh()->integrity_checked_at)->not->toBeNull();

    Storage::disk('local')->put($document->currentVersion->path, 'contenu modifié');
    $this->artisan('documents:verify-integrity')->assertFailed();
    $this->artisan('documents:verify-integrity')->assertFailed();

    expect($document->currentVersion->fresh()->integrity_ok)->toBeFalse()
        ->and($manager->notifications()->where('type', IntegrityAlert::class)->count())->toBe(1)
        ->and($outsider->notifications()->count())->toBe(0)
        ->and(AuditEvent::query()->where('action', 'document.integrity')->where('object_type', 'document')->count())->toBe(1);
    signIn($manager)->getJson('/api/v1/tasks')->assertJsonPath('data.0.kind', 'integrite')->assertJsonPath('data.0.reference', $document->reference);
});

it('signale les échéances de conservation du périmètre, sans les éléments à conserver', function () {
    $rule = fn (string $disposition) => RetentionRule::query()->create(['category' => "Règle {$disposition}", 'duration_months' => 60, 'trigger_event' => 'Clôture', 'final_disposition' => $disposition, 'approved_by' => 'Direction générale', 'approved_at' => now()])->id;
    makeBox(attributes: ['retention_rule_id' => $rule('elimination'), 'date_from' => '2010-01-01', 'date_to' => '2010-12-31']);
    makeBox(attributes: ['retention_rule_id' => $rule('conservation'), 'date_from' => '2010-01-01', 'date_to' => '2010-12-31']);
    $archivist = makeUser(['archiviste']);
    $agent = makeUser(['agent']);

    $this->artisan('retention:notify-due')->assertSuccessful();

    expect($archivist->notifications()->first()?->data)->toMatchArray([
        'title' => 'Échéances de conservation',
        'body' => '1 élément a atteint son échéance et peut être examiné.',
        'href' => '/conservation?tab=echues',
    ])->and($agent->notifications()->count())->toBe(0);
});

it('prévient les valideurs d’une proposition d’élimination puis son auteur de la décision', function () {
    $rule = RetentionRule::query()->create(['category' => 'Pièces comptables', 'duration_months' => 120, 'trigger_event' => 'Clôture', 'final_disposition' => 'elimination', 'approved_by' => 'Direction générale', 'approved_at' => now()]);
    $box = makeBox(attributes: ['retention_rule_id' => $rule->id, 'date_from' => '2010-01-01', 'date_to' => '2010-12-31']);
    $author = makeUser(['responsable_archives'], mfa: true);
    $first = makeUser(['responsable_archives'], mfa: true);
    $second = makeUser(['direction'], mfa: true);

    $proposal = signIn($author)->postJson('/api/v1/disposals', ['item_ids' => ["box:{$box->id}"]])->assertCreated()->json('data');
    expect($first->notifications()->first()?->data['title'])->toBe("Élimination {$proposal['reference']} à valider")
        ->and($second->notifications()->count())->toBe(1)
        ->and($author->notifications()->count())->toBe(0);

    signIn($first)->postJson("/api/v1/disposals/{$proposal['id']}/approve", ['comment' => 'Conforme au référentiel'])->assertOk();
    expect($author->notifications()->count())->toBe(0);
    signIn($second)->postJson("/api/v1/disposals/{$proposal['id']}/approve", ['comment' => 'Conforme au référentiel'])->assertOk();
    expect($author->notifications()->first()?->data['title'])->toBe("Élimination {$proposal['reference']} validée");
});
