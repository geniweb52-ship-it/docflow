<?php

use App\Modules\Archives\Models\Box;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Models\Document;
use App\Modules\Organization\Models\Service;
use App\Modules\Retention\Models\RetentionRule;
use Database\Seeders\DemoDocumentSeeder;
use Database\Seeders\DemoLocationSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoLocationSeeder::class);
    foreach ([['Courrier courant', 60, 'elimination'], ['Dossiers du personnel', 600, 'conservation'], ['Pièces comptables', 120, 'elimination']] as [$category, $months, $disposition]) {
        RetentionRule::query()->create(['category' => $category, 'duration_months' => $months, 'trigger_event' => 'Clôture', 'final_disposition' => $disposition, 'approved_by' => 'Direction générale', 'approved_at' => now()]);
    }
    $this->seed(DemoDocumentSeeder::class);
});

/** Boîte close l'année donnée, soumise à la règle de conservation donnée. */
function dueBox(string $rule = 'Pièces comptables', int $closedIn = 2010): Box
{
    return makeBox(attributes: [
        'retention_rule_id' => RetentionRule::query()->where('category', $rule)->value('id'),
        'date_from' => "{$closedIn}-01-01",
        'date_to' => "{$closedIn}-12-31",
    ]);
}

it('propose, valide deux fois, produit le bordereau puis constate l’élimination', function () {
    $box = dueBox();
    $author = makeUser(['responsable_archives'], mfa: true);
    $first = makeUser(['responsable_archives'], mfa: true);
    $second = makeUser(['direction'], mfa: true);

    // Un document échu (courrier de 2015, 5 ans) avec son fichier
    $documentId = signIn($author)->post('/api/v1/documents', [
        'title' => 'Courrier fournisseur 2015',
        'document_type_id' => DocumentType::query()->where('code', 'COU')->value('id'),
        'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'confidentiality' => 'interne',
        'date' => '2015-06-01',
        'metadata' => ['expediteur' => 'Bois du Sahel', 'date_reception' => '2015-06-02'],
        'file' => UploadedFile::fake()->createWithContent('courrier.pdf', "%PDF-1.4\ncourrier\n"),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $path = Document::query()->findOrFail($documentId)->currentVersion->path;

    $due = signIn($author)->getJson('/api/v1/retention/due?scope=echues&sort=reference')->assertOk()->json('data');
    expect(collect($due)->pluck('id')->all())->toBe(["box:{$box->id}", "document:{$documentId}"]);
    expect($due[0]['due_at'])->toBe('2021-12-31T00:00:00Z');

    $proposal = signIn($author)->postJson('/api/v1/disposals', ['item_ids' => ["box:{$box->id}", "document:{$documentId}"], 'title' => 'Élimination test'])
        ->assertCreated()->assertJsonPath('data.status', 'en_validation')->assertJsonPath('data.items_count', 2)->json('data');
    expect($proposal['reference'])->toMatch('/^PROP-\d{4}-\d{4}$/');
    signIn($author)->getJson('/api/v1/retention/due?scope=echues')->assertJsonPath('data.0.in_proposal', true);

    $decide = fn ($user, string $decision, string $comment = 'Conforme au référentiel') => signIn($user)->postJson("/api/v1/disposals/{$proposal['id']}/{$decision}", ['comment' => $comment]);
    $decide($author, 'approve')->assertForbidden()->assertJsonPath('detail', 'L’auteur de la proposition ne peut pas la valider.');
    $decide($first, 'approve', 'ok')->assertStatus(422);
    $decide($first, 'approve')->assertOk()->assertJsonPath('data.status', 'en_validation');
    $decide($first, 'approve')->assertStatus(409);
    signIn($author)->get("/api/v1/disposals/{$proposal['id']}/bordereau.pdf")->assertStatus(409);
    $decide($second, 'approve')->assertOk()->assertJsonPath('data.status', 'validee')->assertJsonCount(2, 'data.approvals');

    signIn($author)->get("/api/v1/disposals/{$proposal['id']}/bordereau.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $decide($first, 'execute', 'Broyage le 07/12 par le prestataire')->assertOk()->assertJsonPath('data.status', 'executee');

    expect($box->fresh()->status)->toBe(Box::STATUS_DESTROYED)
        ->and(Document::query()->findOrFail($documentId)->status)->toBe('elimine');
    Storage::disk('local')->assertMissing($path);
    signIn($author)->getJson('/api/v1/retention/due?scope=echues')->assertJsonPath('meta.total', 0);
    expect(AuditEvent::query()->where('object_type', 'disposal')->orderBy('seq')->pluck('action')->all())
        ->toBe(['disposal.propose', 'disposal.approve', 'disposal.approve', 'export.run', 'disposal.execute']);
});

it('refuse les éléments non éligibles et libère les éléments d’une proposition refusée', function () {
    $archivist = makeUser(['archiviste']);
    $manager = makeUser(['responsable_archives'], mfa: true);
    $due = dueBox();
    $future = dueBox(closedIn: 2024);
    $kept = dueBox('Dossiers du personnel', 1960);

    $propose = fn (array $boxes) => signIn($archivist)->postJson('/api/v1/disposals', ['item_ids' => array_map(fn (Box $b) => "box:{$b->id}", $boxes)]);
    $propose([$future])->assertStatus(422)->assertJsonPath('errors.item_ids.0', 'Un élément n’a pas encore atteint son échéance.');
    $propose([$kept])->assertStatus(422)->assertJsonPath('errors.item_ids.0', 'Un élément relève de la conservation définitive.');
    signIn($archivist)->postJson('/api/v1/disposals', ['item_ids' => ['box:'.fake()->uuid()]])->assertStatus(422);

    $id = $propose([$due])->assertCreated()->json('data.id');
    $propose([$due])->assertStatus(422)->assertJsonPath('errors.item_ids.0', 'Un élément figure déjà dans une proposition.');

    signIn($archivist)->postJson("/api/v1/disposals/{$id}/approve", ['comment' => 'Conforme'])->assertForbidden();
    signIn($manager)->postJson("/api/v1/disposals/{$id}/execute", ['comment' => 'Trop tôt'])->assertStatus(409);
    signIn($manager)->postJson("/api/v1/disposals/{$id}/reject", ['comment' => 'Dossier encore utile'])->assertOk()->assertJsonPath('data.status', 'refusee');
    $propose([$due])->assertCreated();

    signIn(makeUser(['agent']))->getJson('/api/v1/retention/due')->assertForbidden();
    signIn(makeUser(['agent']))->getJson('/api/v1/disposals')->assertForbidden();
    signIn($archivist)->getJson('/api/v1/retention/rules')->assertOk()->assertJsonCount(3, 'data');
});
