<?php

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Models\Document;
use App\Modules\Organization\Models\Service;
use Database\Seeders\DemoDocumentSeeder;

beforeEach(fn () => $this->seed(DemoDocumentSeeder::class));

/** Fiche documentaire sans fichier, dans un service et un niveau donnés. */
function relatedDoc(string $reference, string $service = 'ACH', string $level = 'interne'): Document
{
    return Document::query()->create([
        'reference' => $reference,
        'title' => "Document {$reference}",
        'document_type_id' => DocumentType::query()->where('code', 'CTR')->value('id'),
        'service_id' => Service::query()->where('code', $service)->value('id'),
        'confidentiality_level_id' => ConfidentialityLevel::query()->where('code', $level)->value('id'),
        'status' => Document::STATUS_DRAFT,
        'document_date' => '2026-03-02',
        'metadata' => [],
    ]);
}

it('relie un avenant à son contrat, visible depuis les deux fiches, puis retire la relation', function () {
    $contract = relatedDoc('DCS-CTR-2026-900001');
    $amendment = relatedDoc('DCS-CTR-2026-900002');
    $agent = makeUser(['agent']);

    signIn($agent)->postJson("/api/v1/documents/{$amendment->id}/relations", ['type' => 'avenant', 'target_reference' => ' dcs-ctr-2026-900001 '])
        ->assertCreated()
        ->assertJsonPath('data.relations.0.relation_type', 'Avenant à')
        ->assertJsonPath('data.relations.0.direction', 'from')
        ->assertJsonPath('data.relations.0.document_id', $contract->id)
        ->assertJsonPath('data.history.0.title', 'Relation ajoutée');

    $relationId = signIn($agent)->getJson("/api/v1/documents/{$contract->id}")
        ->assertJsonPath('data.relations.0.relation_type', 'Modifié par l’avenant')
        ->assertJsonPath('data.relations.0.reference', 'DCS-CTR-2026-900002')
        ->json('data.relations.0.id');
    expect(AuditEvent::query()->where('action', 'document.relate')->value('context'))->toEqual(['relation' => 'Avenant à', 'document_lie' => 'DCS-CTR-2026-900001']);

    // La même relation, dans un sens ou dans l'autre, n'est pas enregistrée deux fois
    signIn($agent)->postJson("/api/v1/documents/{$contract->id}/relations", ['type' => 'avenant', 'target_reference' => 'DCS-CTR-2026-900002'])
        ->assertStatus(422)->assertJsonPath('errors.target_reference.0', 'Cette relation existe déjà.');

    signIn($agent)->deleteJson("/api/v1/documents/{$contract->id}/relations/{$relationId}")->assertOk()->assertJsonCount(0, 'data.relations');
    expect(AuditEvent::query()->where('action', 'document.unrelate')->exists())->toBeTrue();
});

it('refuse une cible hors périmètre ou le document lui-même, et masque les relations hors périmètre', function () {
    $own = relatedDoc('DCS-CTR-2026-900010');
    $secret = relatedDoc('DCS-CTR-2026-900011', level: 'confidentiel');
    $agent = makeUser(['agent']);
    $manager = makeUser(['agent'], level: 'confidentiel');

    signIn($agent)->postJson("/api/v1/documents/{$own->id}/relations", ['type' => 'annexe', 'target_reference' => $secret->reference])
        ->assertStatus(422)->assertJsonPath('errors.target_reference.0', 'Document introuvable ou hors de votre périmètre.');
    signIn($agent)->postJson("/api/v1/documents/{$own->id}/relations", ['type' => 'annexe', 'target_reference' => $own->reference])
        ->assertStatus(422)->assertJsonPath('errors.target_reference.0', 'Un document ne peut pas être relié à lui-même.');
    signIn($agent)->postJson("/api/v1/documents/{$own->id}/relations", ['type' => 'inconnu', 'target_reference' => 'X'])
        ->assertStatus(422)->assertJsonPath('errors.type.0', 'Choisissez le type de relation.');

    // Relation créée par quelqu'un qui voit les deux : l'agent ne la voit pas et ne peut pas la retirer
    $relationId = signIn($manager)->postJson("/api/v1/documents/{$secret->id}/relations", ['type' => 'annexe', 'target_reference' => $own->reference])
        ->assertCreated()->json('data.relations.0.id');
    signIn($agent)->getJson("/api/v1/documents/{$own->id}")->assertJsonCount(0, 'data.relations');
    signIn($agent)->deleteJson("/api/v1/documents/{$own->id}/relations/{$relationId}")->assertNotFound();
    signIn(makeUser(['auditeur'], mfa: true))->postJson("/api/v1/documents/{$own->id}/relations", ['type' => 'annexe', 'target_reference' => $secret->reference])->assertForbidden();
});
