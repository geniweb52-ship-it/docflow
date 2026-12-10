<?php

use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Models\Loan;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use App\Modules\Retention\Models\Disposal;
use App\Modules\Retention\Models\RetentionRule;
use Database\Seeders\DemoLocationSeeder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

it('renvoie le tableau de bord avec une série par jour', function () {
    signIn(makeUser(['agent']));

    $this->getJson('/api/v1/reports/dashboard?period=7j')
        ->assertOk()
        ->assertJsonPath('period.key', '7j')
        ->assertJsonCount(7, 'activity_series')
        ->assertJsonPath('kpis.boxes.value', 0)
        ->assertJsonPath('system', null);
});

it('refuse une période inconnue', function () {
    signIn(makeUser(['agent']));

    $this->getJson('/api/v1/reports/dashboard?period=an')->assertStatus(422);
});

it('limite l\'activité récente aux actions de l\'utilisateur sans audit.view', function () {
    $agent = makeUser(['agent']);
    $other = makeUser(['agent']);
    app(AuditLogger::class)->record('user.update', 'user', actor: $other, objectReference: 'autre');
    app(AuditLogger::class)->record('user.update', 'user', actor: $agent, objectReference: 'moi');

    signIn($agent);
    $this->getJson('/api/v1/reports/dashboard')
        ->assertOk()
        ->assertJsonCount(1, 'recent')
        ->assertJsonPath('recent.0.element', 'moi');

    signIn(makeUser(['auditeur'], mfa: true));
    $this->getJson('/api/v1/reports/dashboard')
        ->assertOk()
        ->assertJsonCount(2, 'recent')
        ->assertJsonPath('system.api_ok', true);
});

it('liste et marque comme lues les notifications de l\'utilisateur', function () {
    $user = makeUser(['agent']);
    $other = makeUser(['agent']);
    foreach ([$user, $other] as $u) {
        DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(), 'type' => 'test', 'notifiable_type' => $u->getMorphClass(), 'notifiable_id' => $u->id,
            'data' => ['title' => 'Prêt validé', 'body' => 'Votre demande est acceptée.', 'href' => '/archives/prets'],
        ]);
    }

    signIn($user);
    $this->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Prêt validé')
        ->assertJsonPath('data.0.read', false);

    $this->postJson('/api/v1/notifications/read')->assertNoContent();
    $this->getJson('/api/v1/notifications')->assertJsonPath('data.0.read', true);
    expect($other->unreadNotifications()->count())->toBe(1);
});

it('exige une session pour le tableau de bord, les tâches et les notifications', function (string $uri) {
    $this->getJson($uri)->assertUnauthorized();
})->with(['/api/v1/reports/dashboard', '/api/v1/tasks', '/api/v1/notifications']);

it('liste les services et les niveaux de confidentialité', function () {
    signIn(makeUser(['agent']));

    $this->getJson('/api/v1/services')->assertOk()->assertJsonCount(7, 'data')->assertJsonStructure(['data' => [['id', 'code', 'name', 'direction', 'users_count']]]);
    $this->getJson('/api/v1/confidentiality-levels')->assertOk()->assertJsonCount(4, 'data')->assertJsonPath('data.0.rank', 1);
});

it('calcule indicateurs, activité et répartition dans le périmètre de l’utilisateur', function () {
    $this->seed(DemoLocationSeeder::class);
    $agent = makeUser(['agent']);
    $manager = makeUser(['responsable_archives'], mfa: true);
    $box = makeBox();
    makeBox();
    makeBox(service: 'CPT');
    $folder = Folder::query()->create(['box_id' => $box->id, 'reference' => 'DCS-DOS-2019-000001', 'title' => 'Avenants 2019', 'confidentiality_level_id' => $box->confidentiality_level_id]);
    Loan::query()->create([
        'reference' => 'PRT-2026-0001', 'box_id' => $box->id, 'folder_id' => $folder->id, 'requester_id' => $agent->id,
        'reason' => 'Audit annuel', 'status' => Loan::OUT, 'requested_at' => now()->subDays(20), 'out_at' => now()->subDays(19), 'due_at' => now()->subDays(3),
    ]);
    Loan::query()->create([
        'reference' => 'PRT-2026-0002', 'box_id' => $box->id, 'requester_id' => $manager->id,
        'reason' => 'Contrôle', 'status' => Loan::REQUESTED, 'requested_at' => now(), 'due_at' => now()->addDays(10),
    ]);

    $dashboard = signIn($agent)->getJson('/api/v1/reports/dashboard?period=7j')->assertOk()
        ->assertJsonPath('kpis.boxes.value', 2)
        ->assertJsonPath('kpis.folders.value', 1)
        ->assertJsonPath('kpis.loans.value', 1)
        ->assertJsonPath('kpis.loans.overdue', 1)
        ->assertJsonPath('overdue.count', 1)
        ->assertJsonPath('overdue.oldest_days', 3)
        ->assertJsonPath('overdue.href', '/archives/prets?tab=miennes')
        ->assertJsonCount(1, 'by_service')
        ->assertJsonPath('by_service.0.count', 2)
        ->json();
    expect(end($dashboard['activity_series'])['entrees'])->toBe(3)
        ->and(collect($dashboard['pending'])->pluck('key')->all())->not->toContain('loans');

    signIn($manager)->getJson('/api/v1/reports/dashboard?period=7j')->assertOk()
        ->assertJsonPath('pending.0.key', 'loans')
        ->assertJsonPath('pending.0.count', 1);
});

it('liste les tâches selon les droits : prêts à valider et éliminations en attente d’avis', function () {
    $this->seed(DemoLocationSeeder::class);
    $agent = makeUser(['agent']);
    $author = makeUser(['responsable_archives'], mfa: true);
    $approver = makeUser(['responsable_archives'], mfa: true);
    $box = makeBox();
    Loan::query()->create([
        'reference' => 'PRT-2026-0003', 'box_id' => $box->id, 'requester_id' => $agent->id,
        'reason' => 'Contrôle', 'status' => Loan::REQUESTED, 'requested_at' => now(), 'due_at' => now()->addDays(10),
    ]);
    $disposal = Disposal::query()->create(['reference' => 'PROP-2026-0001', 'title' => 'Élimination test', 'status' => Disposal::PENDING, 'required_approvals' => 2]);
    $disposal->forceFill(['created_by' => $author->id])->save();

    signIn($agent)->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(0, 'data');
    signIn($author)->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.kind', 'pret');
    signIn($approver)->getJson('/api/v1/tasks')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.due_label', 'Aujourd’hui')
        ->assertJsonPath('data.1.kind', 'elimination')
        ->assertJsonPath('data.1.context', '1re validation requise');

    $disposal->approvals()->create(['approver_id' => $approver->id, 'decision' => 'approve', 'comment' => 'Conforme', 'decided_at' => now()]);
    signIn($approver)->getJson('/api/v1/tasks')->assertJsonCount(1, 'data');
});

it('ajoute aux tâches les prêts à remettre, les retards à relancer et les emprunts à rendre', function () {
    $this->seed(DemoLocationSeeder::class);
    $agent = makeUser(['agent']);
    $other = makeUser(['agent']);
    $manager = makeUser(['responsable_archives'], mfa: true);
    $loan = fn (string $reference, string $status, $due, ?User $by = null) => Loan::query()->create([
        'reference' => $reference, 'box_id' => makeBox()->id, 'requester_id' => ($by ?? $agent)->id, 'reason' => 'Contrôle',
        'status' => $status, 'requested_at' => now()->subDays(20), 'out_at' => $status === Loan::OUT ? now()->subDays(15) : null, 'due_at' => $due,
    ]);
    $loan('PRT-2026-0010', Loan::APPROVED, now()->addDays(10));
    $loan('PRT-2026-0011', Loan::OUT, now()->subDays(10)->startOfDay()); // 10 j de retard : urgent
    $loan('PRT-2026-0012', Loan::OUT, now()->addDays(2)); // échéance proche
    $loan('PRT-2026-0013', Loan::OUT, now()->addDays(20)); // échéance lointaine : rien
    $loan('PRT-2026-0014', Loan::OUT, now()->subDays(2)->startOfDay(), $other); // emprunt d'un autre

    $managerTasks = collect(signIn($manager)->getJson('/api/v1/tasks')->assertOk()->json('data'));
    expect($managerTasks->where('kind', 'remise')->pluck('reference')->all())->toBe(['PRT-2026-0010'])
        ->and($managerTasks->where('kind', 'retard')->pluck('reference')->values()->all())->toBe(['PRT-2026-0011', 'PRT-2026-0014'])
        ->and($managerTasks->firstWhere('reference', 'PRT-2026-0011'))->toMatchArray(['urgent' => true, 'due_label' => '10 j de retard', 'action' => 'Relancer'])
        ->and($managerTasks->firstWhere('reference', 'PRT-2026-0014')['urgent'])->toBeFalse()
        ->and($managerTasks->where('kind', 'retour'))->toBeEmpty();

    $agentTasks = collect(signIn($agent)->getJson('/api/v1/tasks')->assertOk()->json('data'));
    expect($agentTasks->pluck('kind')->unique()->values()->all())->toBe(['retour'])
        ->and($agentTasks->pluck('reference')->all())->toBe(['PRT-2026-0011', 'PRT-2026-0012'])
        ->and($agentTasks->first())->toMatchArray(['urgent' => true, 'due_label' => '10 j de retard'])
        ->and($agentTasks->last())->toMatchArray(['urgent' => false, 'due_label' => 'Bientôt', 'href' => '/archives/prets?tab=miennes']);
});

it('résume dans les tâches les échéances de conservation atteintes, pour qui consulte la conservation', function () {
    $this->seed(DemoLocationSeeder::class);
    $rule = RetentionRule::query()->create(['category' => 'Pièces comptables', 'duration_months' => 120, 'trigger_event' => 'Clôture', 'final_disposition' => 'elimination', 'approved_by' => 'Direction générale', 'approved_at' => now()]);
    $manager = makeUser(['responsable_archives'], mfa: true);
    $tasksOf = fn (User $user) => collect(signIn($user)->getJson('/api/v1/tasks')->assertOk()->json('data'))->where('kind', 'conservation')->values();

    expect($tasksOf($manager))->toBeEmpty();

    // Deux boîtes closes en 2010 et 2012, conservées 10 ans : échues ; une boîte de 2024 : pas encore
    foreach ([2010, 2012, 2024] as $year) {
        makeBox(attributes: ['retention_rule_id' => $rule->id, 'date_from' => "{$year}-01-01", 'date_to' => "{$year}-12-31"]);
    }

    expect($tasksOf($manager))->toHaveCount(1)
        ->and($tasksOf($manager)->first())->toMatchArray(['reference' => '2 éléments', 'due_label' => '31/12', 'action' => 'Traiter', 'href' => '/conservation'])
        ->and($tasksOf(makeUser(['agent'])))->toBeEmpty();
});

/** @param  array<string, mixed>  $attributes */
function dashboardDocument(string $type = 'CTR', string $service = 'ACH', string $level = 'interne', array $attributes = []): Document
{
    static $n = 0;
    $n++;
    DocumentType::query()->firstOrCreate(['code' => $type], ['label' => $type === 'CTR' ? 'Contrat' : 'Facture', 'required_fields' => []]);

    $document = Document::query()->create([
        'reference' => Document::referenceFor($type, 2026, 500 + $n),
        'title' => "Document de tableau de bord {$n}",
        'document_type_id' => DocumentType::query()->where('code', $type)->value('id'),
        'service_id' => Service::query()->where('code', $service)->value('id'),
        'confidentiality_level_id' => ConfidentialityLevel::query()->where('code', $level)->value('id'),
        'status' => Document::STATUS_VALID,
        'document_date' => '2026-03-15',
        'metadata' => [],
        ...$attributes,
    ]);
    DocumentVersion::query()->forceCreate([
        'document_id' => $document->id, 'version_no' => 1, 'is_current' => true, 'path' => "test/{$n}.pdf",
        'original_name' => "{$n}.pdf", 'mime' => 'application/pdf', 'size' => 1000, 'sha256' => str_repeat('a', 64), 'integrity_ok' => true, 'comment' => 'Version initiale',
    ]);

    return $document;
}

it('répartit les documents par type, statut et confidentialité, et filtre par service et type', function () {
    $this->seed(DemoLocationSeeder::class);
    $manager = makeUser(['responsable_archives'], service: 'ACH', level: 'confidentiel', mfa: true);
    makeBox();
    dashboardDocument('CTR');
    dashboardDocument('CTR', level: 'confidentiel');
    dashboardDocument('FAC', attributes: ['status' => Document::STATUS_DRAFT]);
    dashboardDocument('FAC', service: 'CPT'); // hors périmètre

    $data = signIn($manager)->getJson('/api/v1/reports/dashboard')->assertOk()
        ->assertJsonPath('kpis.documents.value', 3)
        ->assertJsonPath('kpis.documents.size_bytes', 3000)
        ->assertJsonPath('volumes.by_type.0.key', 'CTR')
        ->assertJsonPath('volumes.by_type.0.count', 2)
        ->assertJsonPath('volumes.by_type.1.count', 1)
        ->json();
    expect(collect($data['volumes']['by_status'])->pluck('count', 'key')->all())->toBe(['brouillon' => 1, 'valide' => 2])
        ->and(collect($data['volumes']['by_confidentiality'])->pluck('count', 'key')->only(['interne', 'confidentiel'])->all())
        ->toBe(['interne' => 3, 'confidentiel' => 1]); // 1 boîte + 2 documents internes

    // Filtre par type : les boîtes sortent des répartitions, seuls les contrats restent
    signIn($manager)->getJson('/api/v1/reports/dashboard?type=ctr')->assertOk()
        ->assertJsonPath('filters.type', 'CTR')
        ->assertJsonPath('kpis.documents.value', 2)
        ->assertJsonCount(1, 'volumes.by_type')
        ->assertJsonPath('by_service.0.count', 2);

    // Filtre par service hors périmètre : rien n'apparaît
    signIn($manager)->getJson('/api/v1/reports/dashboard?service=CPT')->assertOk()
        ->assertJsonPath('kpis.documents.value', 0)
        ->assertJsonPath('kpis.boxes.value', 0);

    signIn($manager)->getJson('/api/v1/reports/dashboard?service=XXX')->assertStatus(422);
});

it('donne l’occupation du Store par zone et rayonnage aux comptes qui voient les emplacements', function () {
    $this->seed(DemoLocationSeeder::class);
    $box = makeBox(shelf: 'A-R03-T2');
    Folder::query()->create(['box_id' => $box->id, 'reference' => 'DCS-DOS-2019-000901', 'title' => 'Dossier 1', 'confidentiality_level_id' => $box->confidentiality_level_id]);

    $storage = signIn(makeUser(['archiviste']))->getJson('/api/v1/reports/dashboard')->assertOk()->json('storage');
    $zone = collect($storage)->firstWhere('label', 'Zone A');
    expect($zone['boxes'])->toBe(1)
        ->and($zone['folders'])->toBe(1)
        ->and($zone['capacity'])->toBeGreaterThan(0)
        ->and(collect($zone['rows'])->firstWhere('boxes', 1)['label'])->toBe('Zone A › R03');

    signIn(makeUser(['agent']))->getJson('/api/v1/reports/dashboard')->assertJsonPath('storage', null);
});

it('signale les alertes d’intégrité parmi les tâches en attente', function () {
    $document = dashboardDocument();
    $document->versions()->update(['integrity_ok' => false]);

    $pending = signIn(makeUser(['agent']))->getJson('/api/v1/reports/dashboard')->assertOk()->json('pending');
    expect(collect($pending)->firstWhere('key', 'integrity')['count'])->toBe(1);
});

it('exporte les indicateurs en CSV pour export.run, avec journalisation', function () {
    $this->seed(DemoLocationSeeder::class);
    dashboardDocument();

    signIn(makeUser(['agent']))->get('/api/v1/reports/dashboard/export')->assertForbidden();

    $response = signIn(makeUser(['responsable_archives'], mfa: true))->get('/api/v1/reports/dashboard/export?period=7j&type=CTR')->assertOk();
    $csv = $response->streamedContent();
    expect($csv)->toContain('Indicateurs clés')
        ->and($csv)->toContain('Documents par type')
        ->and($csv)->toContain('Contrat;1')
        ->and($csv)->toContain('Occupation du Store')
        ->and(AuditEvent::query()->where('action', 'export.run')->where('object_reference', 'tableau de bord')->exists())->toBeTrue();
});
