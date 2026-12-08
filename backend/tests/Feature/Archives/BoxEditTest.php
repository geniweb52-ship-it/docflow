<?php

use App\Modules\Audit\Models\AuditEvent;
use Database\Seeders\DemoLocationSeeder;

beforeEach(fn () => $this->seed(DemoLocationSeeder::class));

it('modifie la description d’une boîte, dont le métrage, et journalise ancien → nouveau', function () {
    $box = makeBox();
    $archivist = makeUser(['archiviste']);

    signIn($archivist)->getJson("/api/v1/boxes/{$box->id}")->assertJsonPath('data.volume_estimated', true);

    signIn($archivist)->patchJson("/api/v1/boxes/{$box->id}", ['linear_meters' => 0.12, 'condition' => 'Humidité légère', 'title' => $box->title])
        ->assertOk()
        ->assertJsonPath('data.linear_meters', 0.12)
        ->assertJsonPath('data.volume_ml', 0.12)
        ->assertJsonPath('data.volume_estimated', false)
        ->assertJsonPath('data.condition', 'Humidité légère');

    $event = AuditEvent::query()->where('action', 'box.update')->firstOrFail();
    expect($event->context)->toEqual(['État matériel' => 'Bon → Humidité légère', 'Métrage linéaire (m)' => '— → 0.12']);

    signIn($archivist)->patchJson("/api/v1/boxes/{$box->id}", ['date_from' => '2020-01-01', 'date_to' => '2019-01-01'])->assertStatus(422);
    signIn(makeUser(['agent']))->patchJson("/api/v1/boxes/{$box->id}", ['condition' => 'Bon'])->assertForbidden();
});

it('contrôle les changements d’état d’une boîte et réserve le blocage au responsable', function () {
    $box = makeBox();
    $archivist = makeUser(['archiviste']);
    $manager = makeUser(['responsable_archives'], mfa: true);

    signIn($archivist)->getJson("/api/v1/boxes/{$box->id}")->assertJsonCount(3, 'data.allowed_statuses');
    signIn($manager)->getJson("/api/v1/boxes/{$box->id}")->assertJsonCount(4, 'data.allowed_statuses');

    signIn($archivist)->postJson("/api/v1/boxes/{$box->id}/status", ['status' => 'en_consultation', 'reason' => 'Consultation sur place'])
        ->assertOk()->assertJsonPath('data.status', 'en_consultation');
    signIn($archivist)->postJson("/api/v1/boxes/{$box->id}/status", ['status' => 'a_traiter', 'reason' => 'Mauvais état'])
        ->assertStatus(422)->assertJsonPath('errors.status.0', 'Transition impossible depuis « En consultation ».');
    signIn($archivist)->postJson("/api/v1/boxes/{$box->id}/status", ['status' => 'disponible', 'reason' => 'Fin'])->assertStatus(422); // motif trop court
    signIn($archivist)->postJson("/api/v1/boxes/{$box->id}/status", ['status' => 'disponible', 'reason' => 'Consultation terminée'])->assertOk();

    signIn($archivist)->postJson("/api/v1/boxes/{$box->id}/status", ['status' => 'bloquee', 'reason' => 'Infestation constatée'])->assertForbidden();
    signIn($manager)->postJson("/api/v1/boxes/{$box->id}/status", ['status' => 'bloquee', 'reason' => 'Infestation constatée'])->assertOk();
    signIn($archivist)->postJson("/api/v1/boxes/{$box->id}/status", ['status' => 'disponible', 'reason' => 'Traitement terminé'])->assertForbidden();

    expect(AuditEvent::query()->where('action', 'box.status')->count())->toBe(3)
        ->and(AuditEvent::query()->where('action', 'box.status')->orderByDesc('seq')->value('context'))
        ->toEqual(['état' => 'Disponible → Bloquée', 'motif' => 'Infestation constatée']);
});
