<?php

use App\Modules\Audit\Models\AuditEvent;
use Database\Seeders\DemoLocationSeeder;

beforeEach(fn () => $this->seed(DemoLocationSeeder::class));

it('ouvre une campagne, enregistre les scans et clôt avec le rapport d’écarts', function () {
    $placed = makeBox(shelf: 'A-R03-T2');
    $moved = makeBox(shelf: 'A-R03-T2');
    $missing = makeBox(shelf: 'A-R05-T1');
    $elsewhere = makeBox(shelf: 'B-R09-T1');
    $archivist = makeUser(['archiviste']);

    $campaign = signIn($archivist)->postJson('/api/v1/inventories', ['zone' => 'A'])
        ->assertCreated()
        ->assertJsonPath('data.zone_label', 'Zone A')
        ->assertJsonPath('data.expected', 3)
        ->assertJsonPath('data.discrepancies', 0)
        ->json('data');
    expect($campaign['reference'])->toMatch('/^INV-\d{4}-\d{2}$/');
    signIn($archivist)->postJson('/api/v1/inventories', ['zone' => 'A'])
        ->assertStatus(422)->assertJsonPath('errors.zone.0', 'Une campagne est déjà en cours sur cette zone.');

    $scan = fn (string $code, ?string $shelf = null) => signIn($archivist)->postJson("/api/v1/inventories/{$campaign['id']}/findings", ['code' => $code, 'location_code' => $shelf]);
    $scan(strtolower($placed->reference), 'LOC-A-R03-T2')->assertCreated()->assertJsonPath('data.result', 'conforme');
    $scan($moved->reference, 'A-R04-T1')->assertJsonPath('data.result', 'hors_place')->assertJsonPath('data.found_location', 'Zone A › R04 › T1');
    $scan($elsewhere->reference)->assertJsonPath('data.result', 'hors_place')->assertJsonPath('data.expected_location', 'Zone B › R09 › T1');
    $scan('BOX-Z99-T9-0001', 'A-R04-T1')->assertJsonPath('data.result', 'inconnu')->assertJsonPath('data.title', null);
    $scan($placed->reference, 'Z-INCONNUE')->assertStatus(422)->assertJsonPath('errors.location_code.0', 'Tablette inconnue.');

    // En cours, une boîte non encore scannée n'est pas un écart
    signIn($archivist)->getJson("/api/v1/inventories/{$campaign['id']}")
        ->assertJsonPath('data.expected', 3)
        ->assertJsonPath('data.found', 3)
        ->assertJsonPath('data.discrepancies', 3)
        ->assertJsonCount(5, 'data.findings');

    signIn($archivist)->postJson("/api/v1/inventories/{$campaign['id']}/close")->assertOk()
        ->assertJsonPath('data.status', 'cloturee')->assertJsonPath('data.discrepancies', 4);
    signIn($archivist)->postJson("/api/v1/inventories/{$campaign['id']}/close")->assertStatus(409);
    $scan($missing->reference)->assertStatus(409)->assertJsonPath('detail', 'Cette campagne est clôturée.');

    $csv = signIn($archivist)->get("/api/v1/inventories/{$campaign['id']}/report")->assertOk()->streamedContent();
    expect($csv)->toContain("{$missing->reference};\"Boîte de test")->toContain('Non localisé')->toContain('Inconnu');

    signIn($archivist)->getJson('/api/v1/inventories')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.discrepancies', 4);
    signIn($archivist)->getJson("/api/v1/boxes/{$placed->id}")->assertJsonPath('data.history.0.kind', 'inventory');
    expect(AuditEvent::query()->where('object_type', 'inventory')->pluck('action')->all())->toBe(['inventory.create', 'inventory.close']);
});

it('réserve la consultation à inventory.view et les opérations à inventory.manage', function () {
    signIn(makeUser(['agent']))->getJson('/api/v1/inventories')->assertForbidden();
    signIn(makeUser(['agent']))->postJson('/api/v1/inventories', ['zone' => 'A'])->assertForbidden();
    signIn(makeUser(['archiviste']))->postJson('/api/v1/inventories', ['zone' => 'ZZ'])->assertStatus(422)->assertJsonPath('errors.zone.0', 'Choisissez une zone.');
});
