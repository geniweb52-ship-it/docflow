<?php

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Models\Document;
use App\Modules\Organization\Models\Service;
use Database\Seeders\DemoDocumentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoDocumentSeeder::class);
});

function pdfFile(string $name = 'contrat.pdf', string $content = "%PDF-1.4\n% DocFlow test\n"): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

/** @return array<string, mixed> */
function depositPayload(array $overrides = []): array
{
    return [
        'title' => 'Contrat de fourniture — Bois du Sahel',
        'document_type_id' => DocumentType::query()->where('code', 'CTR')->value('id'),
        'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'confidentiality' => 'interne',
        'date' => '2026-03-02',
        'metadata' => ['cocontractant' => 'Bois du Sahel', 'date_signature' => '2026-03-01'],
        'file' => pdfFile(),
        ...$overrides,
    ];
}

it('dépose un document en quarantaine, l’analyse, puis le valide et sert son fichier par URL signée', function () {
    $agent = makeUser(['agent']);

    $created = signIn($agent)->post('/api/v1/documents', depositPayload(), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'quarantaine')
        ->assertJsonPath('data.type', 'Contrat')
        ->assertJsonPath('data.duplicate_of', null)
        ->json('data');
    expect($created['reference'])->toMatch('/^DCS-CTR-2026-\d{6}$/');

    // Analyse lancée après la réponse (antivirus « none » en test) : sortie de quarantaine
    $detail = signIn($agent)->getJson("/api/v1/documents/{$created['id']}")
        ->assertOk()
        ->assertJsonPath('data.status', 'brouillon')
        ->assertJsonPath('data.current_file.av_status', 'sain')
        ->assertJsonPath('data.current_file.integrity_ok', true)
        ->assertJsonPath('data.metadata.Cocontractant', 'Bois du Sahel')
        ->assertJsonPath('data.classification', 'Contrats fournisseurs')
        ->assertJsonPath('data.history.0.title', 'Analyse antivirus')
        ->assertJsonPath('data.history.0.actor', 'Système')
        ->assertJsonPath('data.history.1.title', 'Dépôt')
        ->json('data');
    expect($detail['current_file']['sha256'])->toBe(hash('sha256', "%PDF-1.4\n% DocFlow test\n"));

    // Même contenu déposé à nouveau : doublon signalé
    signIn($agent)->post('/api/v1/documents', depositPayload(), ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.duplicate_of', $created['reference']);

    signIn($agent)->patchJson("/api/v1/documents/{$created['id']}", ['status' => 'valide'])
        ->assertOk()->assertJsonPath('data.status', 'valide')->assertJsonPath('data.history.0.title', 'Validation');

    $link = signIn($agent)->getJson("/api/v1/files/{$detail['current_file']['id']}/download")->assertOk()->json('data');
    expect($link['url'])->toStartWith('/api/v1/files/')->toContain('signature=');
    $this->get($link['url'])->assertOk()->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename=contrat.pdf');
    $this->get(preg_replace('/signature=\w+/', 'signature=falsifiee', $link['url']))->assertForbidden();

    expect(AuditEvent::query()->where('object_id', $created['id'])->pluck('action')->all())
        ->toBe(['document.create', 'document.scan', 'document.update', 'document.download']);
});

it('valide le dépôt : format, métadonnées du type, périmètre', function () {
    $agent = makeUser(['agent']);

    signIn($agent)->post('/api/v1/documents', depositPayload([
        'file' => UploadedFile::fake()->createWithContent('outil.exe', 'MZ'),
        'metadata' => ['cocontractant' => ''],
        'title' => 'ab',
    ]), ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('errors.file.0', 'Le format .exe n’est pas autorisé.')
        ->assertJsonValidationErrors([
            'title' => 'Intitulé obligatoire.',
            'metadata.cocontractant' => 'Cocontractant : champ obligatoire.',
            'metadata.date_signature' => 'Date de signature : champ obligatoire.',
        ]);

    // Hors périmètre : service RH, ou niveau supérieur au maximum autorisé
    signIn($agent)->post('/api/v1/documents', depositPayload(['service_id' => Service::query()->where('code', 'RH')->value('id')]), ['Accept' => 'application/json'])
        ->assertForbidden();
    signIn($agent)->post('/api/v1/documents', depositPayload(['confidentiality' => 'confidentiel']), ['Accept' => 'application/json'])
        ->assertForbidden();
    signIn(makeUser(['auditeur'], mfa: true))->post('/api/v1/documents', depositPayload(), ['Accept' => 'application/json'])->assertForbidden();
    expect(Document::query()->count())->toBe(0);
});

it('assemble un envoi par morceaux', function () {
    config(['docflow.uploads.chunk_size' => 256 * 1024]);
    $agent = makeUser(['agent']);
    $content = '%PDF-1.4'.str_repeat('x', 600 * 1024);

    $upload = signIn($agent)->postJson('/api/v1/uploads', ['filename' => 'gros.pdf', 'size' => strlen($content)])->assertCreated()->json('data');
    foreach (str_split($content, 256 * 1024) as $n => $chunk) {
        signIn($agent)->call('PUT', "/api/v1/uploads/{$upload['id']}/chunks/{$n}", [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_REFERER' => 'http://localhost/', 'HTTP_ACCEPT' => 'application/json'], $chunk)->assertNoContent();
    }
    // Un autre utilisateur ne peut ni compléter ni utiliser cet envoi
    signIn(makeUser(['agent']))->call('PUT', "/api/v1/uploads/{$upload['id']}/chunks/0", [], [], [], ['HTTP_REFERER' => 'http://localhost/', 'HTTP_ACCEPT' => 'application/json'], 'x')->assertForbidden();

    $payload = depositPayload(['upload_id' => $upload['id'], 'original_name' => 'gros.pdf']);
    unset($payload['file']);
    $id = signIn($agent)->postJson('/api/v1/documents', $payload)->assertCreated()->json('data.id');

    signIn($agent)->getJson("/api/v1/documents/{$id}")
        ->assertJsonPath('data.current_file.size', strlen($content))
        ->assertJsonPath('data.current_file.sha256', hash('sha256', $content))
        ->assertJsonPath('data.current_file.original_name', 'gros.pdf');
    signIn($agent)->postJson('/api/v1/uploads', ['filename' => 'virus.exe', 'size' => 10])->assertStatus(422)->assertJsonPath('errors.file.0', 'Le format .exe n’est pas autorisé.');
});

it('filtre la liste par périmètre et gère versions et gel juridique', function () {
    $agent = makeUser(['agent']);
    $manager = makeUser(['responsable_archives'], mfa: true);
    $id = signIn($agent)->post('/api/v1/documents', depositPayload(), ['Accept' => 'application/json'])->json('data.id');
    signIn(makeUser(['agent'], 'RH', 'confidentiel'))->getJson('/api/v1/documents')->assertJsonPath('meta.total', 0);
    signIn(makeUser(['agent'], 'RH', 'confidentiel'))->getJson("/api/v1/documents/{$id}")->assertForbidden();
    signIn($agent)->getJson('/api/v1/documents?q=Bois')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.version', 1);

    signIn($agent)->post("/api/v1/documents/{$id}/versions", ['file' => pdfFile('contrat-v2.pdf', "%PDF-1.4\nv2\n"), 'comment' => 'ab'], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('errors.comment.0', 'Décrivez la modification.');
    signIn($agent)->post("/api/v1/documents/{$id}/versions", ['file' => pdfFile('contrat-v2.pdf', "%PDF-1.4\nv2\n"), 'comment' => 'Avenant signé'], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.version', 2)->assertJsonPath('data.versions.0.comment', 'Avenant signé');

    signIn($agent)->patchJson("/api/v1/documents/{$id}", ['legal_hold' => true, 'reason' => 'Litige fournisseur'])->assertForbidden();
    signIn($manager)->patchJson("/api/v1/documents/{$id}", ['legal_hold' => true, 'reason' => 'Litige fournisseur'])->assertOk()->assertJsonPath('data.legal_hold', true);
    signIn($agent)->post("/api/v1/documents/{$id}/versions", ['file' => pdfFile('v3.pdf', "%PDF-1.4\nv3\n"), 'comment' => 'Troisième version'], ['Accept' => 'application/json'])
        ->assertStatus(409);
    signIn($agent)->patchJson("/api/v1/documents/{$id}", ['title' => 'Nouveau titre'])->assertStatus(409);
});
