<?php

use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Models\Location;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Organization\Models\Service;
use Database\Seeders\DemoLocationSeeder;

beforeEach(fn () => $this->seed(DemoLocationSeeder::class));

function boxPayload(array $overrides = []): array
{
    return [
        'title' => 'Contrats fournisseurs — 2024',
        'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'typology' => 'Contrats et avenants',
        'date_from' => '2024-01-01',
        'date_to' => '2024-12-31',
        'confidentiality' => 'interne',
        'location_id' => Location::query()->where('code', 'A-R01-T1')->value('id'),
        'condition' => 'Bon',
        ...$overrides,
    ];
}

it('ne liste que les boîtes du périmètre (service et confidentialité)', function () {
    makeBox('ACH', 'interne');
    makeBox('ACH', 'confidentiel');
    makeBox('CPT', 'interne');

    $response = signIn(makeUser(['agent'], service: 'ACH', level: 'interne'))->getJson('/api/v1/boxes')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonStructure(['data' => [['id', 'reference', 'qr_code', 'title', 'service', 'date_from', 'date_to', 'location_label', 'confidentiality', 'status', 'folders_count', 'updated_at']]]);

    expect($response->json('data.0.location_label'))->toBe('Zone A › R03 › T2');

    signIn(makeUser(['auditeur'], mfa: true))->getJson('/api/v1/boxes')->assertForbidden();
});

it('filtre par zone, emplacement, statut et texte', function () {
    makeBox(shelf: 'A-R03-T2');
    makeBox(shelf: 'B-R09-T3', attributes: ['status' => 'bloquee', 'title' => 'Factures fournisseurs']);
    $user = makeUser(['archiviste']);

    signIn($user)->getJson('/api/v1/boxes?zone=B')->assertJsonPath('meta.total', 1);
    signIn($user)->getJson('/api/v1/boxes?location='.Location::query()->where('code', 'A-R03')->value('id'))->assertJsonPath('meta.total', 1);
    signIn($user)->getJson('/api/v1/boxes?status=bloquee')->assertJsonPath('meta.total', 1);
    signIn($user)->getJson('/api/v1/boxes?q=factures')->assertJsonPath('meta.total', 1);
});

it('crée une boîte sur une tablette, référencée, positionnée et journalisée', function () {
    $response = signIn(makeUser(['archiviste']))->postJson('/api/v1/boxes', boxPayload())
        ->assertCreated()
        ->assertJsonPath('data.status', 'disponible')
        ->assertJsonPath('data.location_path.5.label', 'T1 · position 1')
        ->assertJsonPath('data.retention.rule', 'Non définie');

    expect($response->json('data.reference'))->toMatch('/^BOX-A01-T1-\d{4}$/')
        ->and(AuditEvent::query()->where('action', 'box.create')->value('object_reference'))->toBe($response->json('data.reference'));

    $tree = signIn(makeUser(['archiviste']))->getJson('/api/v1/locations')->json('data');
    expect(collect($tree)->firstWhere('code', 'A')['occupied'])->toBe(1);
});

it('refuse une tablette pleine, un service hors périmètre et des dates incohérentes', function () {
    $shelf = Location::query()->where('code', 'A-R01-T1')->firstOrFail();
    $shelf->update(['capacity' => 1]);
    makeBox(shelf: 'A-R01-T1');
    $user = makeUser(['archiviste'], service: 'ACH', level: 'interne');

    signIn($user)->postJson('/api/v1/boxes', boxPayload())->assertStatus(422)->assertJsonPath('errors.location_id.0', 'Cette tablette est pleine.');

    signIn($user)->postJson('/api/v1/boxes', boxPayload([
        'location_id' => Location::query()->where('code', 'A-R01-T2')->value('id'),
        'service_id' => Service::query()->where('code', 'RH')->value('id'),
        'date_to' => '2023-01-01',
    ]))
        ->assertStatus(422)
        ->assertJsonPath('errors.service_id.0', 'Ce service ou ce niveau de confidentialité est hors de votre périmètre.')
        ->assertJsonPath('errors.date_to.0', 'La date de fin précède la date de début.');

    signIn($user)->postJson('/api/v1/boxes', boxPayload(['location_id' => Location::query()->where('code', 'A')->value('id')]))
        ->assertStatus(422)->assertJsonPath('errors.location_id.0', 'Choisissez une tablette.');
});

it('montre la fiche d’une boîte du périmètre, et la même réponse pour une boîte hors périmètre ou inexistante', function () {
    $box = makeBox();
    $hidden = makeBox('RH', 'confidentiel');
    $user = makeUser(['agent']);

    signIn($user)->getJson("/api/v1/boxes/{$box->id}")
        ->assertOk()
        ->assertJsonPath('data.reference', $box->reference)
        ->assertJsonPath('data.service.name', 'Achats')
        ->assertJsonPath('data.confidentiality.label', 'Interne')
        ->assertJsonPath('data.history.0.kind', 'create');

    $forbidden = signIn($user)->getJson("/api/v1/boxes/{$hidden->id}")->assertForbidden()->json('detail');
    $missing = signIn($user)->getJson('/api/v1/boxes/0193a1d2-4c7e-7b2a-9f10-000000000000')->assertNotFound()->json('detail');
    expect($forbidden)->toBe($missing);
});

it('ajoute un dossier dans une boîte et l’affiche dans sa fiche et son historique', function () {
    $box = makeBox();
    $user = makeUser(['archiviste']);

    $reference = signIn($user)->postJson("/api/v1/boxes/{$box->id}/folders", ['title' => 'Avenants 2019', 'dates_label' => '01–06/2019'])
        ->assertCreated()->json('data.reference');
    expect($reference)->toMatch('/^DCS-DOS-\d{4}-\d{6}$/');

    signIn($user)->getJson("/api/v1/boxes/{$box->id}")
        ->assertJsonPath('data.folders_count', 1)
        ->assertJsonPath('data.folders.0.dates_label', '01–06/2019')
        ->assertJsonPath('data.history.0.title', 'Dossier ajouté');

    $folder = Folder::query()->where('reference', $reference)->firstOrFail();
    signIn($user)->getJson("/api/v1/folders/{$folder->id}")
        ->assertOk()
        ->assertJsonPath('data.box.reference', $box->reference)
        ->assertJsonPath('data.location_label', "Zone A › R03 › T2 › {$box->reference}")
        ->assertJsonPath('data.documents', []);

    signIn($user)->postJson("/api/v1/boxes/{$box->id}/folders", ['title' => 'x'])->assertStatus(422)->assertJsonPath('errors.title.0', 'Intitulé obligatoire.');
    signIn(makeUser(['agent']))->postJson("/api/v1/boxes/{$box->id}/folders", ['title' => 'Avenants'])->assertForbidden();
});

it('modifie l’intitulé et les dates d’un dossier, journalisé ; refuse sans droit, hors périmètre ou boîte éliminée', function () {
    $box = makeBox();
    $folder = Folder::query()->create(['box_id' => $box->id, 'reference' => 'DCS-DOS-2019-000900', 'title' => 'Avenants', 'dates_label' => '2019', 'confidentiality_level_id' => $box->confidentiality_level_id]);
    $user = makeUser(['archiviste']);

    signIn($user)->patchJson("/api/v1/folders/{$folder->id}", ['title' => ' Avenants signés ', 'dates_label' => '01–06/2019'])
        ->assertOk()
        ->assertJsonPath('data.title', 'Avenants signés')
        ->assertJsonPath('data.dates_label', '01–06/2019')
        ->assertJsonPath('data.history.0.title', 'Modification');
    expect(AuditEvent::query()->where('action', 'folder.update')->value('context'))
        ->toMatchArray(['Intitulé' => 'Avenants → Avenants signés', 'Dates' => '2019 → 01–06/2019']);

    signIn($user)->patchJson("/api/v1/folders/{$folder->id}", ['title' => 'x'])->assertStatus(422)->assertJsonPath('errors.title.0', 'Intitulé obligatoire.');
    signIn(makeUser(['agent']))->patchJson("/api/v1/folders/{$folder->id}", ['title' => 'Avenants'])->assertForbidden();
    $hidden = makeBox('RH', 'confidentiel');
    $hiddenFolder = Folder::query()->create(['box_id' => $hidden->id, 'reference' => 'DCS-DOS-2019-000901', 'title' => 'Paie', 'confidentiality_level_id' => $hidden->confidentiality_level_id]);
    signIn(makeUser(['archiviste'], 'ACH', 'interne'))->patchJson("/api/v1/folders/{$hiddenFolder->id}", ['title' => 'Paie 2019'])->assertForbidden();

    $box->update(['status' => Box::STATUS_DESTROYED]);
    signIn($user)->patchJson("/api/v1/folders/{$folder->id}", ['title' => 'Avenants 2019'])->assertStatus(409);
});

it('résout un code scanné : boîte, dossier, tablette ; refuse un code inconnu ou hors périmètre', function () {
    $box = makeBox();
    $hidden = makeBox('RH', 'confidentiel');
    $folder = Folder::query()->create(['box_id' => $box->id, 'reference' => 'DCS-DOS-2019-000845', 'title' => 'Avenants', 'confidentiality_level_id' => $box->confidentiality_level_id]);
    $user = makeUser(['agent']);

    signIn($user)->getJson('/api/v1/scan/'.strtolower($box->reference))->assertOk()->assertJsonPath('data.type', 'box')->assertJsonPath('data.id', $box->id);
    signIn($user)->getJson("/api/v1/scan/{$folder->reference}")->assertJsonPath('data.type', 'folder');
    signIn($user)->getJson('/api/v1/scan/LOC-A-R03-T2')->assertJsonPath('data.type', 'location')->assertJsonPath('data.label', 'Zone A › R03 › T2');
    signIn($user)->getJson("/api/v1/scan/{$hidden->reference}")->assertForbidden()->assertJsonPath('detail', 'Code inconnu ou hors de votre périmètre.');
    signIn($user)->getJson('/api/v1/scan/INCONNU')->assertForbidden();
});

it('exporte la liste en CSV avec export.run', function () {
    makeBox();

    signIn(makeUser(['archiviste']))->get('/api/v1/boxes/export')->assertForbidden();

    $user = makeUser(['responsable_archives'], mfa: true);
    $csv = signIn($user)->get('/api/v1/boxes/export')->assertOk()->streamedContent();
    expect($csv)->toContain('Référence;Intitulé;Service')->toContain('Achats');
});

it('exporte la liste en XLSX lisible par un tableur', function () {
    $box = makeBox(attributes: ['title' => 'Factures & avoirs <2024>', 'linear_meters' => 0.12]);
    $user = makeUser(['responsable_archives'], mfa: true);

    $response = signIn($user)->get('/api/v1/boxes/export?format=xlsx')->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertDownload('boites.xlsx');

    $zip = new ZipArchive;
    expect($zip->open($response->getFile()->getPathname()))->toBeTrue();
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    expect(simplexml_load_string($sheet))->not->toBeFalse()
        ->and($sheet)->toContain('<t xml:space="preserve">Référence</t>')
        ->toContain($box->reference)
        ->toContain('Factures &amp; avoirs &lt;2024&gt;')
        ->toContain('<v>0.12</v>');

    signIn($user)->get('/api/v1/boxes/export?format=pdf')->assertOk()->assertDownload('boites.csv');
});

it('sert le QR code d’une boîte visible, et imprime étiquette et planche avec label.print', function () {
    $box = makeBox();
    $hidden = makeBox('RH', 'confidentiel');

    $qr = signIn(makeUser(['agent']))->get("/api/v1/boxes/{$box->id}/qr.svg")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    expect($qr->getContent())->toContain('<svg');
    signIn(makeUser(['agent']))->get("/api/v1/boxes/{$hidden->id}/qr.svg")->assertForbidden();
    signIn(makeUser(['agent']))->get("/api/v1/boxes/{$box->id}/label.pdf")->assertForbidden();

    $user = makeUser(['archiviste']);
    $single = signIn($user)->get("/api/v1/boxes/{$box->id}/label.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($single->getContent())->toStartWith('%PDF-');

    $sheet = signIn($user)->post('/api/v1/labels/batch', ['box_ids' => [$box->id, $hidden->id]])->assertOk();
    expect($sheet->getContent())->toStartWith('%PDF-')
        ->and(AuditEvent::query()->where('action', 'label.print')->count())->toBe(2);

    signIn($user)->postJson('/api/v1/labels/batch', ['box_ids' => [$hidden->id]])->assertStatus(422)->assertJsonPath('errors.box_ids.0', 'Sélectionnez au moins une boîte.');
});
