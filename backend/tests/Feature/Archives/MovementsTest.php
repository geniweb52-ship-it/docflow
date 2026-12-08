<?php

use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Location;
use App\Modules\Archives\Models\Movement;
use App\Modules\Audit\Models\AuditEvent;
use Database\Seeders\DemoLocationSeeder;

beforeEach(fn () => $this->seed(DemoLocationSeeder::class));

function move(Box $box, string $to, string $reason = 'Réorganisation du Store', string $type = 'reclassement'): array
{
    return ['object_type' => 'box', 'object_id' => $box->id, 'to_location_code' => $to, 'reason' => $reason, 'movement_type' => $type];
}

it('déplace une boîte vers une tablette, met à jour son emplacement et la journalise', function () {
    $box = makeBox(shelf: 'A-R03-T2');
    $user = makeUser(['archiviste']);

    signIn($user)->postJson('/api/v1/movements', move($box, 'loc-c-r18-t1'))
        ->assertCreated()
        ->assertJsonPath('data.object_reference', $box->reference)
        ->assertJsonPath('data.from_label', 'Zone A › R03 › T2')
        ->assertJsonPath('data.to_label', 'Zone C › R18 › T1')
        ->assertJsonPath('data.reason', 'Réorganisation du Store')
        ->assertJsonPath('data.type', 'reclassement')
        ->assertJsonPath('data.type_label', 'Reclassement');

    expect($box->fresh()->location_id)->toBe(Location::query()->where('code', 'C-R18-T1')->value('id'))
        ->and(AuditEvent::query()->where('action', 'movement.create')->value('object_reference'))->toBe($box->reference);

    signIn($user)->getJson("/api/v1/boxes/{$box->id}")
        ->assertJsonPath('data.location_path.5.label', 'T1 · position 1')
        ->assertJsonPath('data.history.0.kind', 'movement')
        ->assertJsonPath('data.history.0.detail', 'Zone A › R03 › T2 → Zone C › R18 › T1 · motif : réorganisation du store');

    signIn($user)->getJson('/api/v1/movements')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.actor', $user->name);
});

it('refuse une tablette inconnue, identique, pleine, une boîte bloquée et un dossier seul', function () {
    $box = makeBox(shelf: 'A-R03-T2');
    $blocked = makeBox(shelf: 'A-R03-T2', attributes: ['status' => 'bloquee']);
    Location::query()->where('code', 'A-R01-T1')->update(['capacity' => 1]);
    makeBox(shelf: 'A-R01-T1');
    $user = makeUser(['archiviste']);

    signIn($user)->postJson('/api/v1/movements', move($box, 'Z-R99-T9'))->assertStatus(422)->assertJsonPath('errors.to_location_code.0', 'Emplacement inconnu.');
    signIn($user)->postJson('/api/v1/movements', move($box, 'A-R03-T2'))->assertStatus(422)->assertJsonPath('detail', 'La boîte est déjà sur cette tablette.');
    signIn($user)->postJson('/api/v1/movements', move($box, 'A-R01-T1'))->assertStatus(422)->assertJsonPath('detail', 'La tablette A-R01-T1 est pleine.');
    signIn($user)->postJson('/api/v1/movements', move($blocked, 'C-R18-T1'))->assertStatus(422)->assertJsonPath('detail', 'Cette boîte est bloquée et ne peut pas être déplacée.');
    signIn($user)->postJson('/api/v1/movements', [...move($box, 'C-R18-T1'), 'object_type' => 'folder'])->assertStatus(422)->assertJsonPath('errors.object_id.0', 'Le déplacement d’un dossier seul n’est pas prévu en V1 : déplacez sa boîte.');

    expect(Movement::query()->count())->toBe(0);
});

it('réserve les déplacements à movement.create et au périmètre', function () {
    $hidden = makeBox('RH', 'confidentiel');

    signIn(makeUser(['agent']))->postJson('/api/v1/movements', move($hidden, 'C-R18-T1'))->assertForbidden();
    signIn(makeUser(['agent']))->getJson('/api/v1/movements')->assertForbidden();
    signIn(makeUser(['archiviste'], service: 'ACH', level: 'interne'))->postJson('/api/v1/movements', move($hidden, 'C-R18-T1'))->assertForbidden();

    // Registre : les déplacements de boîtes hors périmètre n'apparaissent pas
    signIn(makeUser(['archiviste'], service: 'RH', level: 'confidentiel'))->postJson('/api/v1/movements', move($hidden, 'C-R18-T1'))->assertCreated();
    signIn(makeUser(['archiviste'], service: 'ACH', level: 'interne'))->getJson('/api/v1/movements')->assertJsonPath('meta.total', 0);
});

it('exige un type de mouvement connu', function () {
    $box = makeBox(shelf: 'A-R03-T2');
    signIn(makeUser(['archiviste']))->postJson('/api/v1/movements', move($box, 'C-R18-T1', type: 'teleportation'))
        ->assertStatus(422)->assertJsonPath('errors.movement_type.0', 'Choisissez le type de mouvement.');
});
