<?php

use App\Modules\Archives\Models\BoxIncident;
use App\Modules\Archives\Models\Folder;
use App\Modules\Audit\Models\AuditEvent;
use Database\Seeders\DemoLocationSeeder;

beforeEach(fn () => $this->seed(DemoLocationSeeder::class));

it('ouvre une fiche d’incident sur une boîte, puis la clôt avec la mesure prise', function () {
    $box = makeBox();
    $folder = Folder::query()->create(['box_id' => $box->id, 'reference' => 'DOS-2026-990001', 'title' => 'Dossier abîmé', 'dates_label' => '2024', 'confidentiality_level_id' => $box->confidentiality_level_id]);
    $user = makeUser(['archiviste']);

    $incident = signIn($user)->postJson("/api/v1/boxes/{$box->id}/incidents", [
        'type' => 'humidite',
        'severity' => 'majeure',
        'description' => 'Traces d’humidité sur le fond de la boîte.',
        'immediate_action' => 'Boîte isolée sur la tablette du haut.',
        'folder_id' => $folder->id,
    ])->assertCreated()
        ->assertJsonPath('data.type_label', 'Humidité')
        ->assertJsonPath('data.status', 'ouverte')
        ->assertJsonPath('data.folder.reference', 'DOS-2026-990001')
        ->json('data');
    expect($incident['reference'])->toMatch('/^INC-\d{4}-\d{4}$/');

    $show = signIn($user)->getJson("/api/v1/boxes/{$box->id}")->assertOk();
    $show->assertJsonPath('data.incidents.0.reference', $incident['reference'])
        ->assertJsonPath('data.open_incidents', 1)
        ->assertJsonPath('data.history.0.title', 'Incident matériel signalé');
    signIn($user)->getJson('/api/v1/boxes?incident=ouvert')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.open_incidents', 1);

    signIn($user)->postJson("/api/v1/incidents/{$incident['id']}/resolve", ['resolution' => ''])->assertUnprocessable()
        ->assertJsonPath('errors.resolution.0', 'Indiquez la mesure prise (5 caractères minimum).');
    signIn($user)->postJson("/api/v1/incidents/{$incident['id']}/resolve", ['resolution' => 'Boîte remplacée, dossier séché.'])->assertOk()
        ->assertJsonPath('data.status', 'traitee')
        ->assertJsonPath('data.resolved_by', $user->name);
    signIn($user)->postJson("/api/v1/incidents/{$incident['id']}/resolve", ['resolution' => 'Encore une fois.'])->assertConflict();
    signIn($user)->getJson('/api/v1/boxes?incident=ouvert')->assertJsonPath('meta.total', 0);

    expect(AuditEvent::query()->where('object_id', $box->id)->whereIn('action', ['box.incident', 'box.incident_resolved'])->count())->toBe(2);
});

it('valide la fiche et réserve le signalement à box.update sur le périmètre', function () {
    $box = makeBox();
    $other = makeBox();
    $foreignFolder = Folder::query()->create(['box_id' => $other->id, 'reference' => 'DOS-2026-990002', 'title' => 'Autre boîte', 'dates_label' => '2024', 'confidentiality_level_id' => $other->confidentiality_level_id]);
    $hidden = makeBox('RH', 'confidentiel');
    $payload = ['type' => 'infestation', 'severity' => 'critique', 'description' => 'Insectes visibles dans les dossiers.'];

    signIn(makeUser(['agent']))->postJson("/api/v1/boxes/{$box->id}/incidents", $payload)->assertForbidden();
    signIn(makeUser(['archiviste']))->postJson("/api/v1/boxes/{$hidden->id}/incidents", $payload)->assertForbidden();

    signIn(makeUser(['archiviste']))->postJson("/api/v1/boxes/{$box->id}/incidents", ['type' => 'feu', 'severity' => 'x', 'description' => 'abc', 'folder_id' => $foreignFolder->id])
        ->assertUnprocessable()
        ->assertJsonPath('errors.type.0', 'Choisissez la nature de l’incident.')
        ->assertJsonPath('errors.severity.0', 'Choisissez la gravité.')
        ->assertJsonPath('errors.description.0', 'Décrivez l’incident (5 caractères minimum).')
        ->assertJsonPath('errors.folder_id.0', 'Ce dossier n’appartient pas à la boîte.');

    expect(BoxIncident::query()->count())->toBe(0);
});

it('compte les incidents ouverts dans les tâches du tableau de bord', function () {
    $box = makeBox();
    $user = makeUser(['responsable_archives'], mfa: true);
    signIn($user)->postJson("/api/v1/boxes/{$box->id}/incidents", ['type' => 'poussiere', 'severity' => 'mineure', 'description' => 'Boîte très poussiéreuse.'])->assertCreated();

    $pending = collect(signIn($user)->getJson('/api/v1/reports/dashboard')->assertOk()->json('pending'));
    expect($pending->firstWhere('key', 'incidents'))->toMatchArray(['count' => 1, 'href' => '/archives/boites?incident=ouvert']);
});
