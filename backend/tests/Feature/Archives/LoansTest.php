<?php

use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Models\Loan;
use App\Modules\Audit\Models\AuditEvent;
use Database\Seeders\DemoLocationSeeder;
use Illuminate\Support\Carbon;

beforeEach(fn () => $this->seed(DemoLocationSeeder::class));

function makeFolder(?object $box = null): Folder
{
    $box ??= makeBox();

    return Folder::query()->create([
        'box_id' => $box->id,
        'reference' => 'DCS-DOS-2019-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
        'title' => 'Avenants 2019',
        'confidentiality_level_id' => $box->confidentiality_level_id,
    ]);
}

function loanPayload(Folder $folder, int $days = 14): array
{
    return ['folder_id' => $folder->id, 'reason' => 'Contrôle du marché 2019', 'due_at' => Carbon::today()->addDays($days)->toDateString()];
}

it('suit le cycle complet : demande, approbation, remise, retour', function () {
    $folder = makeFolder();
    $agent = makeUser(['agent']);
    $manager = makeUser(['responsable_archives'], mfa: true);

    $loan = signIn($agent)->postJson('/api/v1/loans', loanPayload($folder))->assertCreated()->json('data');
    expect($loan['reference'])->toMatch('/^PRT-\d{4}-\d{4}$/');

    signIn($agent)->getJson('/api/v1/loans')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('counts.miennes', 1)
        ->assertJsonPath('data.0.status', 'demande')
        ->assertJsonPath('data.0.object_reference', $folder->reference)
        ->assertJsonPath('data.0.requester', $agent->name);

    signIn($manager)->getJson('/api/v1/loans?tab=demandes')->assertJsonPath('meta.total', 1);
    signIn($manager)->postJson("/api/v1/loans/{$loan['id']}/checkout")->assertStatus(409);
    signIn($manager)->postJson("/api/v1/loans/{$loan['id']}/approve")->assertOk()->assertJsonPath('data.status', 'approuve')->assertJsonPath('data.approver', $manager->name);
    signIn($manager)->postJson("/api/v1/loans/{$loan['id']}/checkout")->assertOk()->assertJsonPath('data.status', 'sorti');
    expect($folder->fresh()->status)->toBe('prete');

    signIn($manager)->postJson("/api/v1/loans/{$loan['id']}/return", ['condition' => 'Incomplet'])
        ->assertStatus(422)->assertJsonPath('errors.condition.0', 'Décrivez le problème constaté (5 caractères minimum).');
    signIn($manager)->postJson("/api/v1/loans/{$loan['id']}/return", ['condition' => 'Incomplet — avenant n° 2 manquant'])
        ->assertOk()->assertJsonPath('data.status', 'retourne')->assertJsonPath('data.return_condition', 'Incomplet — avenant n° 2 manquant');
    expect($folder->fresh()->status)->toBe('en_place');

    // Historique du dossier et de sa boîte, liste des prêts du dossier
    signIn($manager)->getJson("/api/v1/folders/{$folder->id}")
        ->assertJsonPath('data.loans.0.status', 'retourne')
        ->assertJsonPath('data.history.0.kind', 'loan_return')
        ->assertJsonPath('data.history.1.kind', 'loan_out');
    signIn($manager)->getJson("/api/v1/boxes/{$folder->box_id}")->assertJsonPath('data.history.0.title', 'Retour de prêt');

    expect(AuditEvent::query()->where('object_type', 'loan')->pluck('action')->all())
        ->toBe(['loan.request', 'loan.approve', 'loan.checkout', 'loan.return']);
});

it('valide la demande : motif, échéance, objet déjà en prêt, périmètre', function () {
    $folder = makeFolder();
    $agent = makeUser(['agent']);

    signIn($agent)->postJson('/api/v1/loans', [...loanPayload($folder), 'reason' => 'abc', 'due_at' => Carbon::today()->toDateString()])
        ->assertStatus(422)
        ->assertJsonPath('errors.reason.0', 'Le motif doit comporter au moins 5 caractères.')
        ->assertJsonPath('errors.due_at.0', 'La date de retour doit être postérieure à aujourd’hui.');
    signIn($agent)->postJson('/api/v1/loans', loanPayload($folder, 61))->assertStatus(422)->assertJsonPath('errors.due_at.0', 'La durée d’un prêt est limitée à 60 jours.');

    signIn($agent)->postJson('/api/v1/loans', loanPayload($folder))->assertCreated();
    signIn($agent)->postJson('/api/v1/loans', loanPayload($folder))->assertStatus(422)->assertJsonPath('detail', 'Une demande est déjà en cours pour cet objet.');
    // La boîte entière non plus, tant qu'un de ses dossiers est demandé
    signIn($agent)->postJson('/api/v1/loans', [...loanPayload($folder), 'folder_id' => null, 'box_id' => $folder->box_id])->assertStatus(422);

    $hidden = makeFolder(makeBox('RH', 'confidentiel'));
    signIn($agent)->postJson('/api/v1/loans', loanPayload($hidden))->assertForbidden();
    signIn(makeUser(['auditeur'], mfa: true))->postJson('/api/v1/loans', loanPayload($folder))->assertForbidden();
});

it('refuse l’auto-approbation, exige un motif de refus et réserve les décisions à loan.approve', function () {
    $folder = makeFolder();
    $manager = makeUser(['responsable_archives'], mfa: true);
    $agent = makeUser(['agent']);

    $own = signIn($manager)->postJson('/api/v1/loans', loanPayload($folder))->json('data.id');
    signIn($manager)->postJson("/api/v1/loans/{$own}/approve")->assertForbidden()->assertJsonPath('detail', 'Vous ne pouvez pas approuver votre propre demande.');
    signIn($agent)->postJson("/api/v1/loans/{$own}/reject", ['comment' => 'Non nécessaire'])->assertForbidden();

    $other = makeUser(['responsable_archives'], mfa: true);
    signIn($other)->postJson("/api/v1/loans/{$own}/reject", ['comment' => 'Non'])->assertStatus(422)->assertJsonPath('errors.comment.0', 'Indiquez le motif du refus.');
    signIn($other)->postJson("/api/v1/loans/{$own}/reject", ['comment' => 'Dossier en cours d’audit'])->assertOk()->assertJsonPath('data.status', 'refuse');

    // L'agent ne voit que ses propres prêts
    signIn($agent)->getJson('/api/v1/loans?tab=demandes')->assertJsonPath('meta.total', 0);
});

it('affiche les retards et relance les emprunteurs par notification', function () {
    $folder = makeFolder();
    $agent = makeUser(['agent']);
    $manager = makeUser(['responsable_archives'], mfa: true);
    Loan::query()->create([
        'reference' => 'PRT-2026-0001', 'box_id' => $folder->box_id, 'folder_id' => $folder->id, 'requester_id' => $agent->id,
        'reason' => 'Audit annuel', 'status' => Loan::OUT, 'requested_at' => now()->subDays(20), 'out_at' => now()->subDays(19), 'due_at' => now()->subDay(),
    ]);

    signIn($manager)->getJson('/api/v1/loans?tab=retard')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.status', 'en_retard')->assertJsonPath('counts.retard', 1);
    signIn($manager)->getJson('/api/v1/me')->assertJsonPath('counters.overdue_loans', 1);
    signIn($agent)->getJson('/api/v1/me')->assertJsonPath('counters.overdue_loans', 0);
    signIn($manager)->postJson('/api/v1/loans/remind-overdue')->assertOk()->assertJsonPath('data.sent', 1);
    signIn($agent)->getJson('/api/v1/notifications')->assertJsonPath('data.0.title', 'Prêt PRT-2026-0001 en retard');
    signIn($agent)->postJson('/api/v1/loans/remind-overdue')->assertForbidden();
});
