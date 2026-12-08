<?php

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditChainVerifier;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function writeEvents(int $n): void
{
    $logger = app(AuditLogger::class);
    foreach (range(1, $n) as $i) {
        $logger->record('box.update', 'box', context: ['champ' => "valeur {$i}"], actorLabel: 'test');
    }
}

it('chaîne chaque évènement au précédent', function () {
    writeEvents(3);
    $events = AuditEvent::query()->orderBy('seq')->get();

    expect($events[0]->prev_hash)->toBe(AuditLogger::GENESIS)
        ->and($events[1]->prev_hash)->toBe($events[0]->hash)
        ->and($events[2]->prev_hash)->toBe($events[1]->hash)
        ->and(app(AuditChainVerifier::class)->verify())->toMatchArray(['valid' => true, 'checked' => 3]);

    $this->artisan('audit:verify')->expectsOutputToContain('Chaîne intègre : 3')->assertSuccessful();
});

it('refuse toute modification ou suppression du journal', function (string $sql) {
    writeEvents(1);
    expect(fn () => DB::statement($sql))->toThrow(QueryException::class, 'écriture seule');
})->with([
    'update' => "update audit_events set result = 'refuse'",
    'delete' => 'delete from audit_events',
    'truncate' => 'truncate audit_events',
]);

it('détecte une ligne modifiée ou supprimée en contournant le déclencheur', function () {
    writeEvents(4);
    $target = AuditEvent::query()->orderBy('seq')->skip(1)->first();

    // Simule un accès direct à la base par un administrateur malveillant
    DB::statement('alter table audit_events disable trigger audit_events_no_update_delete');
    DB::table('audit_events')->where('id', $target->id)->update(['context' => json_encode(['champ' => 'falsifié'])]);

    $result = app(AuditChainVerifier::class)->verify();
    expect($result['valid'])->toBeFalse()
        ->and($result['broken_at'])->toBe($target->id)
        ->and($result['checked'])->toBe(1);
    $this->artisan('audit:verify')->assertFailed();

    DB::table('audit_events')->where('id', $target->id)->delete();
    expect(app(AuditChainVerifier::class)->verify()['reason'])->toContain('Lien rompu');
    DB::statement('alter table audit_events enable trigger audit_events_no_update_delete');
});

it('ne journalise jamais de secret', function () {
    app(AuditLogger::class)->record('auth.password', 'session', context: ['password' => 'x', 'token' => 'y', 'code' => '123456', 'motif' => 'ok'], actorLabel: 'test');
    expect(AuditEvent::query()->sole()->context)->toBe(['motif' => 'ok']);
});

it('réserve la consultation du journal à audit.view', function () {
    writeEvents(2);

    signIn(makeUser(['agent']))->getJson('/api/v1/audit-events')->assertForbidden();

    $auditor = makeUser(['auditeur'], mfa: true);
    signIn($auditor)->getJson('/api/v1/audit-events?action=box.update')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.action_label', 'Modification de boîte')
        ->assertJsonStructure(['data' => [['id', 'occurred_at', 'actor', 'action', 'action_label', 'object_type', 'object_reference', 'result', 'ip', 'user_agent', 'context', 'hash']]]);

    signIn($auditor)->getJson('/api/v1/audit-events/verify')->assertOk()->assertJsonPath('data.ok', true)->assertJsonPath('data.checked', 2);
    signIn($auditor)->getJson('/api/v1/audit-events/facets')->assertOk()->assertJsonPath('data.actors', collect([$auditor->username, 'test'])->sort()->values()->all());
});

it('exporte en CSV le journal filtré, et trace l’export', function () {
    writeEvents(3);
    app(AuditLogger::class)->record('box.create', 'box', actorLabel: 'test', objectReference: 'B-0042');

    signIn(makeUser(['agent']))->get('/api/v1/audit-events/export')->assertForbidden();

    $auditor = makeUser(['auditeur'], mfa: true);
    $csv = signIn($auditor)->get('/api/v1/audit-events/export?action=box.update')->assertOk()->streamedContent();
    $lines = array_values(array_filter(explode("\n", $csv)));
    expect($lines)->toHaveCount(4)
        ->and($lines[0])->toStartWith("\xEF\xBB\xBFDate;Utilisateur;Action")
        ->and($lines[1])->toContain(';test;"Modification de boîte";box;');

    $csv = signIn($auditor)->get('/api/v1/audit-events/export?q=b-0042')->assertOk()->streamedContent();
    expect(array_values(array_filter(explode("\n", $csv))))->toHaveCount(2)->and($csv)->toContain('Création de boîte');

    expect(AuditEvent::query()->where('action', 'audit.export')->count())->toBe(2);
});
