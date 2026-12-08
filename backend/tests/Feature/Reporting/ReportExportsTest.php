<?php

use App\Modules\Archives\Models\Loan;
use App\Modules\Archives\Models\Movement;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Organization\Models\Service;
use App\Modules\Retention\Models\RetentionRule;
use Database\Seeders\DemoArchiveSeeder;
use Database\Seeders\DemoDocumentSeeder;
use Database\Seeders\DemoLocationSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/** Rapports §4.13 : mouvements, prêts (retards), consultations, échéances — limités au périmètre et journalisés. */
beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoLocationSeeder::class);
});

function exportedCsv(TestResponse $response): string
{
    return $response->assertOk()->streamedContent();
}

it('exporte les mouvements du périmètre sur une période et par type', function () {
    $box = makeBox();
    $hidden = makeBox('RH', 'confidentiel');
    $base = ['from_location_id' => $box->location_id, 'to_location_id' => $box->location_id, 'from_label' => 'Zone A › R03', 'to_label' => 'Zone B › R01'];
    Movement::query()->create([...$base, 'box_id' => $box->id, 'reason' => 'Réorganisation', 'movement_type' => 'transfert', 'moved_at' => '2026-11-10 09:00:00']);
    Movement::query()->create([...$base, 'box_id' => $box->id, 'reason' => 'Ancien', 'movement_type' => 'transfert', 'moved_at' => '2026-09-01 09:00:00']);
    Movement::query()->create([...$base, 'box_id' => $box->id, 'reason' => 'Retour de prêt', 'movement_type' => 'retour', 'moved_at' => '2026-11-12 09:00:00']);
    Movement::query()->create([...$base, 'box_id' => $hidden->id, 'reason' => 'Hors périmètre', 'movement_type' => 'transfert', 'moved_at' => '2026-11-11 09:00:00']);

    signIn(makeUser(['archiviste']))->get('/api/v1/movements/export')->assertForbidden();

    $user = makeUser(['responsable_archives'], mfa: true);
    $csv = exportedCsv(signIn($user)->get('/api/v1/movements/export?from=2026-11-01&to=2026-11-30&type=transfert'));

    expect($csv)->toContain('Date;Boîte;Service;Type;De;Vers;Motif;Par')
        ->toContain("\"10/11/2026 09:00\";{$box->reference};Achats;Transfert;")
        ->not->toContain('Ancien')->not->toContain('Retour de prêt')->not->toContain('Hors périmètre');
    expect(AuditEvent::query()->where('action', 'export.run')->sole()->context)->toMatchArray(['export' => 'mouvements', 'lignes' => '1']);
});

it('exporte les prêts en retard avec le nombre de jours de retard', function () {
    $box = makeBox();
    $agent = makeUser(['agent']);
    Loan::query()->create([
        'reference' => 'PRT-2026-0001', 'box_id' => $box->id, 'requester_id' => $agent->id, 'reason' => 'Audit annuel',
        'status' => Loan::OUT, 'requested_at' => now()->subDays(20), 'out_at' => now()->subDays(19), 'due_at' => now()->subDays(3),
    ]);
    Loan::query()->create([
        'reference' => 'PRT-2026-0002', 'box_id' => $box->id, 'requester_id' => $agent->id, 'reason' => 'Contrôle',
        'status' => Loan::RETURNED, 'requested_at' => now()->subDays(40), 'out_at' => now()->subDays(39), 'due_at' => now()->subDays(30),
        'returned_at' => now()->subDays(25), 'return_condition' => 'Bon',
    ]);
    $manager = makeUser(['responsable_archives'], mfa: true);

    $late = exportedCsv(signIn($manager)->get('/api/v1/loans/export?tab=retard'));
    expect($late)->toContain('Jours de retard')->toContain('PRT-2026-0001')->toContain(';"En retard";')->toContain(';3;')
        ->not->toContain('PRT-2026-0002');

    $history = exportedCsv(signIn($manager)->get('/api/v1/loans/export?tab=historique'));
    expect($history)->toContain('PRT-2026-0002')->toContain(';Retourné;')->toContain(';5;Bon;');

    signIn($manager)->get('/api/v1/loans/export?tab=miennes')->assertStatus(422);
    signIn($agent)->get('/api/v1/loans/export')->assertForbidden();
});

it('exporte les consultations journalisées des seuls documents du périmètre, réservé aux lecteurs du journal', function () {
    $this->seed([DemoUserSeeder::class, DemoArchiveSeeder::class, DemoDocumentSeeder::class]);
    $manager = makeUser(['responsable_archives'], level: 'confidentiel', mfa: true);
    $visible = Document::query()->visibleTo($manager)->firstOrFail();
    $hidden = Document::query()->whereKeyNot($visible->id)->firstOrFail();
    $hidden->forceFill(['service_id' => Service::query()->where('code', 'RH')->value('id')])->save();
    $reader = makeUser(['agent'], attributes: ['name' => 'Awa Ndiaye']);
    $audit = app(AuditLogger::class);
    $audit->record('document.download', $visible, context: ['version' => 2], actor: $reader);
    $audit->record('document.view', $visible, context: ['acces' => 'partage'], actor: $reader);
    $audit->record('document.download', $hidden, actor: $reader);
    $this->travel(-40)->days();
    $audit->record('document.download', $visible, context: ['version' => 1], actor: $reader);
    $this->travelBack();

    $csv = exportedCsv(signIn($manager)->get('/api/v1/reports/consultations/export'));
    $lines = array_values(array_filter(explode("\n", trim($csv))));

    expect($lines)->toHaveCount(3)
        ->and($csv)->toContain('Date;Action;Document;Intitulé')
        ->toContain(";Téléchargement;{$visible->reference};")->toContain(';"Awa Ndiaye";Périmètre;2')
        ->toContain(';Consultation;')->toContain(';"Awa Ndiaye";Partage;')
        ->not->toContain($hidden->reference);

    expect(substr_count(exportedCsv(signIn($manager)->get('/api/v1/reports/consultations/export?from='.now()->subDays(60)->toDateString())), 'Téléchargement'))->toBe(2);
    signIn(makeUser(['direction'], mfa: true))->get('/api/v1/reports/consultations/export')->assertForbidden();
});

it('exporte les échéances de conservation avec le sort final', function () {
    $rule = RetentionRule::query()->create(['category' => 'Pièces comptables', 'duration_months' => 120, 'trigger_event' => 'Clôture', 'final_disposition' => 'elimination', 'approved_by' => 'Direction générale', 'approved_at' => now()]);
    $due = makeBox(attributes: ['retention_rule_id' => $rule->id, 'date_from' => '2010-01-01', 'date_to' => '2010-12-31']);
    $upcoming = makeBox(attributes: ['retention_rule_id' => $rule->id, 'date_from' => '2020-01-01', 'date_to' => '2020-12-31']);
    $hidden = makeBox('RH', 'confidentiel', attributes: ['retention_rule_id' => $rule->id, 'date_from' => '2010-01-01', 'date_to' => '2010-12-31']);
    $manager = makeUser(['responsable_archives'], mfa: true);

    $csv = exportedCsv(signIn($manager)->get('/api/v1/retention/due/export?scope=echues'));

    expect($csv)->toContain('Référence;Nature;Intitulé;Service;Règle;Échéance;"Sort final";"Gel juridique";"Déjà proposé"')
        ->toContain("{$due->reference};Boîte;")->toContain(';Élimination;Non;Non')
        ->not->toContain($upcoming->reference)->not->toContain($hidden->reference);
    expect(exportedCsv(signIn($manager)->get('/api/v1/retention/due/export?scope=a_venir')))->toContain($upcoming->reference);
    signIn(makeUser(['archiviste']))->get('/api/v1/retention/due/export')->assertForbidden();
});
