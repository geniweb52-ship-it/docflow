<?php

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Classification\Models\ClassificationNode;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use App\Modules\Retention\Models\RetentionRule;
use Database\Seeders\DemoDocumentSeeder;
use Illuminate\Http\UploadedFile;

function referentialAdmin(): User
{
    return makeUser(['admin_fonctionnel'], service: 'DIR', mfa: true);
}

it('réserve l’administration des référentiels à admin.access', function () {
    $archivist = makeUser(['archiviste'], mfa: true);

    signIn($archivist)->postJson('/api/v1/admin/services', [])->assertForbidden();
    signIn($archivist)->postJson('/api/v1/admin/document-types', [])->assertForbidden();
    signIn($archivist)->postJson('/api/v1/admin/classification', [])->assertForbidden();
});

it('crée un service, refuse un code en double, journalise', function () {
    signIn(referentialAdmin())->postJson('/api/v1/admin/services', ['code' => 'qal', 'name' => ' Qualité ', 'direction' => 'Direction générale'])
        ->assertCreated()
        ->assertJsonPath('data.code', 'QAL')
        ->assertJsonPath('data.name', 'Qualité')
        ->assertJsonPath('data.users_count', 0);

    expect(AuditEvent::query()->where('action', 'service.create')->value('object_reference'))->toBe('QAL');

    signIn(referentialAdmin())->postJson('/api/v1/admin/services', ['code' => 'ACH', 'name' => 'Achats bis', 'direction' => 'DAF'])
        ->assertStatus(422)->assertJsonPath('errors.code.0', 'Ce code existe déjà.');
});

it('crée un type documentaire rattaché à une règle de conservation', function () {
    RetentionRule::query()->create(['category' => 'Factures', 'duration_months' => 120, 'trigger_event' => 'cloture', 'final_disposition' => 'destruction', 'approved_by' => 'Direction générale', 'approved_at' => now()]);
    $payload = [
        'code' => 'FAC', 'label' => 'Facture', 'retention_rule' => 'Factures',
        'required_fields' => [['key' => 'numero', 'label' => 'Numéro', 'type' => 'text'], ['key' => 'montant', 'label' => 'Montant', 'type' => 'number']],
    ];

    signIn(referentialAdmin())->postJson('/api/v1/admin/document-types', $payload)
        ->assertCreated()
        ->assertJsonPath('data.retention_rule', 'Factures')
        ->assertJsonCount(2, 'data.required_fields');
    expect(DocumentType::query()->where('code', 'FAC')->first()?->retentionRule?->category)->toBe('Factures');

    signIn(referentialAdmin())->postJson('/api/v1/admin/document-types', [...$payload, 'retention_rule' => 'Inconnue', 'required_fields' => [['key' => 'a', 'label' => 'A1', 'type' => 'text'], ['key' => 'a', 'label' => 'A2', 'type' => 'text']]])
        ->assertStatus(422)
        ->assertJsonPath('errors.code.0', 'Ce code existe déjà.')
        ->assertJsonPath('errors.retention_rule.0', 'Règle de conservation obligatoire.')
        ->assertJson(['errors' => ['required_fields.1.key' => ['Deux champs portent le même nom.']]]);
});

it('ajoute une rubrique dont le code prolonge celui de la parente', function () {
    $root = ClassificationNode::query()->create(['code' => '3', 'label' => 'Finances', 'version' => 1]);

    signIn(referentialAdmin())->postJson('/api/v1/admin/classification', ['parent_id' => $root->id, 'code' => '3.4', 'label' => 'Trésorerie'])
        ->assertCreated()->assertJsonPath('data.parent_id', $root->id);
    expect(AuditEvent::query()->where('action', 'classification.create')->value('object_reference'))->toBe('3.4');

    signIn(referentialAdmin())->postJson('/api/v1/admin/classification', ['parent_id' => $root->id, 'code' => '4.1', 'label' => 'Ailleurs'])
        ->assertStatus(422)->assertJsonPath('errors.code.0', 'Le code doit être de la forme 3.n.');
    signIn(referentialAdmin())->postJson('/api/v1/admin/classification', ['parent_id' => '', 'code' => '3', 'label' => 'Doublon'])
        ->assertStatus(422)->assertJsonPath('errors.code.0', 'Ce code existe déjà.');
});

it('modifie et désactive un service, puis le refuse à la saisie', function () {
    $service = Service::query()->where('code', 'QUA')->firstOrFail();
    $member = makeUser(['agent'], service: 'QUA');

    signIn(referentialAdmin())->patchJson("/api/v1/admin/services/{$service->id}", ['name' => ' Qualité & sécurité ', 'code' => 'XXX'])
        ->assertOk()->assertJsonPath('data.name', 'Qualité & sécurité')->assertJsonPath('data.code', 'QUA');
    signIn(referentialAdmin())->patchJson("/api/v1/admin/services/{$service->id}", ['active' => false])
        ->assertStatus(422)->assertJsonPath('errors.active.0', '1 compte(s) non suspendu(s) sont rattachés à ce service : changez-les de service d’abord.');

    $member->update(['status' => User::STATUS_SUSPENDED]);
    signIn(referentialAdmin())->patchJson("/api/v1/admin/services/{$service->id}", ['active' => false])->assertOk()->assertJsonPath('data.active', false);
    signIn(referentialAdmin())->getJson('/api/v1/services')->assertJsonFragment(['code' => 'QUA', 'active' => false]);
    signIn(referentialAdmin())->postJson('/api/v1/admin/users', ['name' => 'Awa Fall', 'username' => 'a.fall', 'email' => 'a.fall@example.test', 'service_id' => $service->id, 'roles' => ['agent'], 'max_confidentiality' => 'interne'])
        ->assertStatus(422)->assertJsonValidationErrors('service_id');

    $history = signIn(referentialAdmin())->getJson("/api/v1/admin/history/services/{$service->id}")->assertOk()->json('data');
    expect($history)->toHaveCount(2)
        ->and($history[0]['action'])->toBe('Modification de service')
        ->and($history[0]['changes'])->toBe(['actif' => 'oui → non'])
        ->and($history[1]['changes'])->toBe(['nom' => 'Qualité → Qualité & sécurité']);
});

it('modifie un type documentaire et bloque le dépôt une fois désactivé', function () {
    $this->seed(DemoDocumentSeeder::class);
    $rule = RetentionRule::query()->create(['category' => 'Contrats longs', 'duration_months' => 360, 'trigger_event' => 'Fin du contrat', 'final_disposition' => 'conservation', 'approved_by' => 'Direction générale', 'approved_at' => now()]);
    $type = DocumentType::query()->where('code', 'CTR')->firstOrFail();

    signIn(referentialAdmin())->patchJson("/api/v1/admin/document-types/{$type->id}", [
        'label' => 'Contrat ou convention', 'retention_rule' => 'Contrats longs',
        'required_fields' => [['key' => 'cocontractant', 'label' => 'Cocontractant', 'type' => 'text']],
    ])->assertOk()->assertJsonPath('data.label', 'Contrat ou convention')->assertJsonPath('data.retention_rule', 'Contrats longs')->assertJsonCount(1, 'data.required_fields');
    expect($type->fresh()->retention_rule_id)->toBe($rule->id)
        ->and(AuditEvent::query()->where('action', 'document_type.update')->first()?->context)->toHaveKey('règle de conservation');

    signIn(referentialAdmin())->patchJson("/api/v1/admin/document-types/{$type->id}", ['active' => false])->assertOk();
    signIn(makeUser(['agent']))->post('/api/v1/documents', [
        'title' => 'Contrat', 'document_type_id' => $type->id, 'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'confidentiality' => 'interne', 'date' => '2026-03-02', 'metadata' => ['cocontractant' => 'X'],
        'file' => UploadedFile::fake()->createWithContent('c.pdf', "%PDF-1.4\n"),
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('document_type_id');
});

it('renomme et désactive les rubriques en versionnant le plan de classement', function () {
    $root = ClassificationNode::query()->create(['code' => '3', 'label' => 'Finances', 'version' => 1]);
    $child = ClassificationNode::query()->create(['parent_id' => $root->id, 'code' => '3.1', 'label' => 'Budget', 'version' => 1]);

    signIn(referentialAdmin())->patchJson("/api/v1/admin/classification/{$child->id}", ['label' => 'Budget et prévisions'])
        ->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.label', 'Budget et prévisions');
    signIn(referentialAdmin())->patchJson("/api/v1/admin/classification/{$child->id}", ['label' => 'Budget et prévisions'])->assertJsonPath('data.version', 2);

    signIn(referentialAdmin())->patchJson("/api/v1/admin/classification/{$root->id}", ['active' => false])
        ->assertStatus(422)->assertJsonPath('errors.active.0', 'Désactivez d’abord les sous-rubriques actives.');
    signIn(referentialAdmin())->patchJson("/api/v1/admin/classification/{$child->id}", ['active' => false])->assertOk();
    signIn(referentialAdmin())->patchJson("/api/v1/admin/classification/{$root->id}", ['active' => false])->assertOk()->assertJsonPath('data.active', false);

    signIn(referentialAdmin())->postJson('/api/v1/admin/classification', ['parent_id' => $root->id, 'code' => '3.2', 'label' => 'Trésorerie'])
        ->assertStatus(422)->assertJsonPath('errors.parent_id.0', 'Rubrique parente inconnue ou désactivée.');
    signIn(referentialAdmin())->patchJson("/api/v1/admin/classification/{$child->id}", ['active' => true])
        ->assertStatus(422)->assertJsonPath('errors.active.0', 'Réactivez d’abord la rubrique parente.');
});

it('crée puis modifie une règle de conservation avec approbation et motif', function () {
    $payload = ['category' => 'Marchés publics', 'duration_years' => 10, 'trigger_event' => 'Fin du marché', 'final_disposition' => 'elimination', 'approved_by' => 'Direction générale', 'approved_at' => '2026-11-30'];

    signIn(makeUser(['responsable_archives'], mfa: true))->postJson('/api/v1/admin/retention-rules', $payload)->assertForbidden();
    $rule = signIn(referentialAdmin())->postJson('/api/v1/admin/retention-rules', $payload)
        ->assertCreated()->assertJsonPath('data.duration_months', 120)->assertJsonPath('data.document_types_count', 0)->json('data');
    signIn(referentialAdmin())->postJson('/api/v1/admin/retention-rules', [...$payload, 'approved_at' => now()->addDay()->toDateString(), 'final_disposition' => 'detruire'])
        ->assertStatus(422)
        ->assertJsonPath('errors.category.0', 'Cette catégorie existe déjà.')
        ->assertJsonPath('errors.approved_at.0', 'La date d’approbation ne peut pas être dans le futur.')
        ->assertJsonPath('errors.final_disposition.0', 'Sort final obligatoire.');

    signIn(referentialAdmin())->patchJson("/api/v1/admin/retention-rules/{$rule['id']}", [...$payload, 'duration_years' => 15])
        ->assertStatus(422)->assertJsonPath('errors.reason.0', 'Indiquez le motif de la modification (5 caractères minimum).');
    signIn(referentialAdmin())->patchJson("/api/v1/admin/retention-rules/{$rule['id']}", [...$payload, 'duration_years' => 15, 'approved_at' => '2026-12-05', 'reason' => 'Note de service DG du 05/12/2026'])
        ->assertOk()->assertJsonPath('data.duration_months', 180);

    $event = AuditEvent::query()->where('action', 'retention_rule.update')->firstOrFail();
    expect($event->object_reference)->toBe('Marchés publics')
        ->and($event->context)->toEqual(['durée' => '10 ans → 15 ans', 'approuvée le' => '30/11/2026 → 05/12/2026', 'motif' => 'Note de service DG du 05/12/2026']);
    signIn(referentialAdmin())->getJson("/api/v1/admin/history/retention-rules/{$rule['id']}")->assertJsonCount(2, 'data');
});
