<?php

use App\Modules\Archives\Models\Location;
use App\Modules\Audit\Models\AuditEvent;
use Database\Seeders\DemoLocationSeeder;

beforeEach(fn () => $this->seed(DemoLocationSeeder::class));

function locationId(string $code): string
{
    return (string) Location::query()->where('code', $code)->value('id');
}

it('réserve l’arborescence à location.view et sa gestion à location.manage', function () {
    signIn(makeUser(['agent']))->getJson('/api/v1/locations')->assertForbidden();
    signIn(makeUser(['direction'], mfa: true))->postJson('/api/v1/locations', [])->assertForbidden();
    signIn(makeUser(['direction'], mfa: true))->patchJson('/api/v1/locations/'.locationId('A'), ['label' => 'X'])->assertForbidden();
});

it('renvoie l’arborescence avec chemins et capacités agrégées', function () {
    $response = signIn(makeUser(['archiviste']))->getJson('/api/v1/locations')->assertOk();

    $byCode = collect($response->json('data'))->keyBy('code');
    expect($byCode)->toHaveCount(2 + 4 + 20 + 40 + 80)
        ->and($byCode['A-R03-T2'])->toMatchArray(['type' => 'tablette', 'path_label' => 'Zone A › R03 › T2', 'capacity' => 8, 'occupied' => 0, 'boxes_count' => 0])
        ->and($byCode['A-R03-TR1']['path_label'])->toBe('Zone A › R03 › Travée 1')
        ->and($byCode['A']['path_label'])->toBe('Zone A')
        ->and($byCode['A']['capacity'])->toBe(6 * 4 * 8)
        ->and($byCode['D']['capacity'])->toBe(2 * 4 * 4)
        ->and($byCode['STORE']['parent_id'])->toBe($byCode['USINE']['id']);
});

it('crée un niveau du type qui suit celui du parent, journalisé', function () {
    signIn(makeUser(['archiviste']))->postJson('/api/v1/locations', [
        'parent_id' => locationId('A-R01-TR1'), 'label' => ' T9 ', 'code' => 'a-r01-t9', 'capacity' => 6,
    ])
        ->assertCreated()
        ->assertJsonPath('data.type', 'tablette')
        ->assertJsonPath('data.code', 'A-R01-T9')
        ->assertJsonPath('data.path_label', 'Zone A › R01 › T9')
        ->assertJsonPath('data.capacity', 6);

    expect(AuditEvent::query()->where('action', 'location.create')->value('object_reference'))->toBe('A-R01-T9');

    signIn(makeUser(['archiviste']))->postJson('/api/v1/locations', [
        'parent_id' => locationId('A'), 'label' => 'R21', 'code' => 'A-R21', 'capacity' => 6,
    ])->assertCreated()->assertJsonPath('data.type', 'rayonnage')->assertJsonPath('data.capacity', null);
});

it('crée un site racine quand aucun parent n’est fourni', function () {
    signIn(makeUser(['archiviste']))->postJson('/api/v1/locations', ['label' => 'Usine Rufisque', 'code' => 'usine-2'])
        ->assertCreated()
        ->assertJsonPath('data.type', 'site')
        ->assertJsonPath('data.parent_id', null)
        ->assertJsonPath('data.code', 'USINE-2')
        ->assertJsonPath('data.capacity', null);
});

it('refuse un code en double ou invalide, une tablette sans capacité et un niveau sous une tablette', function () {
    $user = makeUser(['archiviste']);

    signIn($user)->postJson('/api/v1/locations', ['parent_id' => locationId('A-R01-TR1'), 'label' => 'T1', 'code' => 'A-R01-T1'])
        ->assertStatus(422)
        ->assertJsonPath('errors.code.0', 'Ce code existe déjà.')
        ->assertJsonPath('errors.capacity.0', 'Indiquez la capacité en boîtes.');

    signIn($user)->postJson('/api/v1/locations', ['parent_id' => locationId('A-R01-T1'), 'label' => 'X', 'code' => 'A B'])
        ->assertStatus(422)
        ->assertJsonPath('errors.parent_id.0', 'Impossible de créer un niveau sous cet emplacement.')
        ->assertJsonPath('errors.code.0', 'Code invalide (lettres, chiffres et tirets).');
});

it('modifie le libellé et la capacité d’une tablette, sans toucher au code', function () {
    $user = makeUser(['archiviste']);

    signIn($user)->patchJson('/api/v1/locations/'.locationId('A-R01-T1'), ['label' => 'T1 bis', 'capacity' => 10, 'code' => 'HACK'])
        ->assertOk()
        ->assertJsonPath('data.label', 'T1 bis')
        ->assertJsonPath('data.capacity', 10)
        ->assertJsonPath('data.code', 'A-R01-T1');
    expect(AuditEvent::query()->where('action', 'location.update')->count())->toBe(1);

    // La capacité d'un niveau supérieur est calculée, jamais saisie
    signIn($user)->patchJson('/api/v1/locations/'.locationId('A'), ['capacity' => 3])->assertOk()->assertJsonPath('data.capacity', 6 * 4 * 8 + 2);

    signIn($user)->patchJson('/api/v1/locations/'.locationId('A'), ['label' => ''])->assertStatus(422)->assertJsonPath('errors.label.0', 'Le libellé est obligatoire.');
});
