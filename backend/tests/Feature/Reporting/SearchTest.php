<?php

use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Models\Location;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Models\Document;
use App\Modules\Organization\Models\Service;
use Database\Seeders\DemoLocationSeeder;

beforeEach(function () {
    $this->seed(DemoLocationSeeder::class);
    DocumentType::query()->create(['code' => 'CTR', 'label' => 'Contrat', 'required_fields' => []]);
    DocumentType::query()->create(['code' => 'FAC', 'label' => 'Facture', 'required_fields' => []]);
});

/** @param  array<string, mixed>  $attributes */
function searchDocument(string $title, string $type = 'CTR', string $service = 'ACH', string $level = 'interne', array $attributes = []): Document
{
    static $n = 0;
    $n++;

    return Document::query()->create([
        'reference' => Document::referenceFor($type, 2024, $n),
        'title' => $title,
        'document_type_id' => DocumentType::query()->where('code', $type)->value('id'),
        'service_id' => Service::query()->where('code', $service)->value('id'),
        'confidentiality_level_id' => ConfidentialityLevel::query()->where('code', $level)->value('id'),
        'status' => Document::STATUS_VALID,
        'document_date' => '2024-03-15',
        'metadata' => [],
        ...$attributes,
    ]);
}

function searchFolder(string $title, string $service = 'ACH', string $level = 'interne'): Folder
{
    $box = makeBox($service, $level);

    return Folder::query()->create([
        'box_id' => $box->id,
        'reference' => $box->reference.'-D01',
        'title' => $title,
        'confidentiality_level_id' => ConfidentialityLevel::query()->where('code', $level)->value('id'),
    ]);
}

it('réserve la recherche à search.use', function () {
    signIn(makeUser(['admin_fonctionnel'], mfa: true))->getJson('/api/v1/search?q=contrat')->assertForbidden();
});

it('applique le périmètre avant tout, y compris dans les facettes', function () {
    searchDocument('Contrat de maintenance');
    searchDocument('Contrat de prestation comptable', service: 'CPT');
    searchDocument('Contrat confidentiel de fourniture', level: 'confidentiel');
    searchDocument('Contrat en quarantaine', attributes: ['status' => Document::STATUS_QUARANTINE]);

    $response = signIn(makeUser(['agent'], service: 'ACH', level: 'interne'))->getJson('/api/v1/search?q=contrat')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.title', 'Contrat de maintenance')
        ->assertJsonPath('data.0.href', fn (string $href) => str_starts_with($href, '/documents/'));

    expect(collect($response->json('meta.facets.service'))->pluck('count', 'value')->all())->toBe(['ACH' => 1])
        ->and(collect($response->json('meta.facets.confidentiality'))->pluck('value')->all())->toBe(['interne']);
});

it('trouve sans tenir compte des accents ni du pluriel, et surligne l’extrait', function () {
    searchDocument('Marché général de fournitures', attributes: ['metadata' => ['fournisseur' => 'Société Générale des Eaux']]);
    searchDocument('Note de service');

    $hit = signIn(makeUser(['agent']))->getJson('/api/v1/search?q=generale+eaux')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->json('data.0');

    expect($hit['title'])->toBe('Marché général de fournitures')
        ->and(collect($hit['snippet'])->where('match', true)->pluck('text')->all())->toBe(['Générale', 'Eaux']);
});

it('compte chaque facette sans son propre filtre et cherche aussi les dossiers physiques', function () {
    searchDocument('Contrat cadre fournisseurs');
    searchDocument('Facture fournisseurs mars', type: 'FAC');
    searchFolder('Contrats fournisseurs 2019');

    $response = signIn(makeUser(['agent']))->getJson('/api/v1/search?q=fournisseur&type[]=FAC')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.kind', 'fac');

    expect(collect($response->json('meta.facets.type'))->pluck('count', 'value')->all())
        ->toBe(['CTR' => 1, 'dossier_physique' => 1, 'FAC' => 1]);

    signIn(makeUser(['agent']))->getJson('/api/v1/search?q=fournisseur&support[]=papier')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.kind', 'dossier_physique')
        ->assertJsonPath('data.0.date_label', '2019')
        ->assertJsonPath('data.0.support_label', fn (string $label) => str_starts_with($label, 'Papier · ') && str_contains($label, '› BOX-'));
});

it('trouve une référence saisie telle quelle', function () {
    $document = searchDocument('Avenant n°2');

    signIn(makeUser(['agent']))->getJson('/api/v1/search?q='.substr($document->reference, 0, 12))
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.reference', $document->reference);
});

it('exporte les résultats en CSV avec export.run, export tracé', function () {
    searchDocument('Contrat de maintenance');
    searchDocument('Contrat de nettoyage');

    signIn(makeUser(['agent']))->get('/api/v1/reports/search/export?q=contrat')->assertForbidden();

    $csv = signIn(makeUser(['direction'], mfa: true))->get('/api/v1/reports/search/export?q=contrat')->assertOk()->streamedContent();
    expect(array_values(array_filter(explode("\n", $csv))))->toHaveCount(3)
        ->and($csv)->toContain('Type;Référence;Intitulé');
    expect(AuditEvent::query()->where('action', 'export.run')->value('object_reference'))->toBe('recherche');
});

it('filtre par statut, par zone de rangement et par auteur', function () {
    $author = makeUser(['archiviste']);
    $draft = searchDocument('Contrat brouillon', attributes: ['status' => Document::STATUS_DRAFT]);
    $draft->forceFill(['created_by' => $author->id])->save();
    searchDocument('Contrat validé');
    $folder = searchFolder('Contrats papier'); // boîte sur A-R03-T2, zone A
    $zoneA = Location::query()->where('code', 'A')->value('id');

    $user = makeUser(['responsable_archives'], mfa: true);
    $response = signIn($user)->getJson('/api/v1/search?q=contrat')->assertOk()->assertJsonPath('meta.total', 3);
    $facets = $response->json('meta.facets');
    expect(collect($facets['status'])->pluck('count', 'value')->all())->toMatchArray(['doc_brouillon' => 1, 'doc_valide' => 1, 'boite_disponible' => 1])
        ->and(collect($facets['location'])->pluck('label', 'value')->all())->toBe([$zoneA => 'Zone A'])
        ->and(collect($facets['author'])->pluck('label', 'value')->all())->toBe([$author->id => $author->name]);

    signIn($user)->getJson('/api/v1/search?q=contrat&status[]=doc_brouillon')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $draft->id);
    signIn($user)->getJson("/api/v1/search?q=contrat&location[]={$zoneA}")->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $folder->id);
    signIn($user)->getJson("/api/v1/search?q=contrat&author[]={$author->id}")->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $draft->id);
    signIn($user)->getJson('/api/v1/search?q=contrat&author[]=pas-un-uuid')->assertStatus(422);
});
