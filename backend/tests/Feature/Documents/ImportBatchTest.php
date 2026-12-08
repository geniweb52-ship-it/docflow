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

/**
 * Paramètres communs d'un lot de contrats du service ACH, et ses fichiers attendus.
 *
 * @param  list<array{name: string, size: int, title: string}>  $files
 * @return array<string, mixed>
 */
function batchPayload(array $files, array $overrides = []): array
{
    return [
        'label' => 'Contrats 2026 numérisés',
        'document_type_id' => DocumentType::query()->where('code', 'CTR')->value('id'),
        'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'confidentiality' => 'interne',
        'date' => '2026-03-02',
        'metadata' => ['cocontractant' => 'Bois du Sahel', 'date_signature' => '2026-03-01'],
        'files' => $files,
        ...$overrides,
    ];
}

/** @return array{name: string, size: int, title: string} */
function expectedFile(string $name, string $content): array
{
    return ['name' => $name, 'size' => strlen($content), 'title' => "Pièce {$name}"];
}

it('importe un lot fichier par fichier, signale doublons et erreurs, se reprend puis se clôt avec son rapport', function () {
    $agent = makeUser(['agent']);
    $a = "%PDF-1.4\n% lot A\n";
    $b = "%PDF-1.4\n% lot B, un peu plus long\n";

    $batch = signIn($agent)->postJson('/api/v1/import-batches', batchPayload([
        expectedFile('a.pdf', $a),
        expectedFile('b.pdf', $b),
        expectedFile('copie-a.pdf', $a),
        ['name' => 'outil.exe', 'size' => 2, 'title' => 'Exécutable'],
    ]))->assertCreated()
        ->assertJsonPath('data.status', 'en_cours')
        ->assertJsonPath('data.counts.total', 4)
        ->assertJsonPath('data.counts.en_attente', 3)
        ->assertJsonPath('data.items.3.status', 'erreur')
        ->assertJsonPath('data.items.3.error', 'Le format .exe n’est pas autorisé.')
        ->json('data');
    expect($batch['reference'])->toMatch('/^LOT-\d{4}-\d{4}$/');
    [$itemA, $itemB, $itemCopy] = $batch['items'];
    $url = fn (array $item) => "/api/v1/import-batches/{$batch['id']}/items/{$item['id']}";

    $imported = signIn($agent)->post($url($itemA), ['file' => UploadedFile::fake()->createWithContent('a.pdf', $a)], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.status', 'importe')->json('data.document');
    $document = Document::query()->findOrFail($imported['id']);
    expect($document->title)->toBe('Pièce a.pdf')
        ->and($document->metadata['cocontractant'])->toBe('Bois du Sahel')
        ->and(AuditEvent::query()->where(['action' => 'document.create', 'object_id' => $document->id])->value('context')['lot'])->toBe($batch['reference']);

    // Reprise : un fichier déjà importé n'est pas importé deux fois
    signIn($agent)->post($url($itemA), ['file' => UploadedFile::fake()->createWithContent('a.pdf', $a)], ['Accept' => 'application/json'])
        ->assertStatus(409);

    // Fichier qui ne correspond pas à l'attendu : en erreur, puis renvoyé correctement
    signIn($agent)->post($url($itemB), ['file' => UploadedFile::fake()->createWithContent('b.pdf', 'autre')], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('errors.file.0', 'Le fichier reçu ne correspond pas au fichier attendu (taille différente).');
    signIn($agent)->post($url($itemB), ['file' => UploadedFile::fake()->createWithContent('b.pdf', $b)], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.status', 'importe')->assertJsonPath('data.error', null);

    // Même contenu qu'un document existant : doublon, aucun document créé
    $count = Document::query()->count();
    signIn($agent)->post($url($itemCopy), ['file' => UploadedFile::fake()->createWithContent('copie-a.pdf', $a)], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.status', 'doublon')->assertJsonPath('data.duplicate_of.reference', $document->reference);
    expect(Document::query()->count())->toBe($count);

    signIn($agent)->postJson("/api/v1/import-batches/{$batch['id']}/close")->assertOk()
        ->assertJsonPath('data.status', 'clos')
        ->assertJsonPath('data.counts.importe', 2)
        ->assertJsonPath('data.counts.doublon', 1)
        ->assertJsonPath('data.counts.erreur', 1);
    expect(AuditEvent::query()->where('action', 'import.close')->value('context'))
        ->toEqual(['importes' => '2', 'doublons' => '1', 'erreurs' => '1', 'non_envoyes' => '0']);
    signIn($agent)->post($url($itemCopy), ['file' => UploadedFile::fake()->createWithContent('copie-a.pdf', $a)], ['Accept' => 'application/json'])
        ->assertStatus(409);

    $report = signIn($agent)->get("/api/v1/import-batches/{$batch['id']}/report")->assertOk()->streamedContent();
    expect($report)->toContain('a.pdf;'.strlen($a).';"Pièce a.pdf";Importé;'.$document->reference)
        ->toContain('outil.exe;2;Exécutable;Erreur');
});

it('reconnaît un doublon d’un document déjà déposé', function () {
    $agent = makeUser(['agent']);
    $content = "%PDF-1.4\n% déjà là\n";
    $existing = signIn($agent)->post('/api/v1/import-batches', batchPayload([expectedFile('premier.pdf', $content), expectedFile('second.pdf', $content)]), ['Accept' => 'application/json'])
        ->assertCreated()->json('data');

    $first = signIn($agent)->post("/api/v1/import-batches/{$existing['id']}/items/{$existing['items'][0]['id']}", ['file' => UploadedFile::fake()->createWithContent('premier.pdf', $content)], ['Accept' => 'application/json'])
        ->assertOk()->json('data.document');
    signIn($agent)->post("/api/v1/import-batches/{$existing['id']}/items/{$existing['items'][1]['id']}", ['file' => UploadedFile::fake()->createWithContent('second.pdf', $content)], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.status', 'doublon')
        ->assertJsonPath('data.document', null)
        ->assertJsonPath('data.duplicate_of.reference', $first['reference']);
});

it('réserve le lot à son auteur et contrôle les paramètres et le périmètre', function () {
    $agent = makeUser(['agent']);
    $other = makeUser(['agent']);
    $batch = signIn($agent)->postJson('/api/v1/import-batches', batchPayload([expectedFile('a.pdf', 'x')]))->assertCreated()->json('data');

    signIn($other)->getJson("/api/v1/import-batches/{$batch['id']}")->assertNotFound();
    signIn($other)->getJson('/api/v1/import-batches')->assertOk()->assertJsonCount(0, 'data');
    signIn($agent)->getJson('/api/v1/import-batches')->assertOk()->assertJsonPath('data.0.counts.en_attente', 1);
    signIn(makeUser(['auditeur']))->getJson('/api/v1/import-batches')->assertForbidden();

    signIn($agent)->postJson('/api/v1/import-batches', batchPayload([expectedFile('a.pdf', 'x'), expectedFile('a.pdf', 'x')], ['metadata' => []]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['files.1.name' => 'Ce fichier figure déjà dans le lot.', 'metadata.cocontractant']);
    signIn($agent)->postJson('/api/v1/import-batches', batchPayload([expectedFile('a.pdf', 'x')], [
        'service_id' => Service::query()->where('code', '!=', 'ACH')->value('id'),
    ]))->assertForbidden();
});
