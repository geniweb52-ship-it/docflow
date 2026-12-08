<?php

use App\Modules\Classification\Models\DocumentType;
use App\Modules\Organization\Models\Service;
use Database\Seeders\DemoDocumentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoDocumentSeeder::class);
});

it('enregistre des mots-clés nettoyés au dépôt, les rend cherchables et modifiables', function () {
    $agent = makeUser(['agent']);
    $id = signIn($agent)->post('/api/v1/documents', [
        'title' => 'Contrat de fourniture',
        'document_type_id' => DocumentType::query()->where('code', 'CTR')->value('id'),
        'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'confidentiality' => 'interne',
        'date' => '2026-03-02',
        'metadata' => ['cocontractant' => 'Bois du Sahel', 'date_signature' => '2026-03-01'],
        'keywords' => ['  teck   massif ', 'Teck Massif', 'livraison'],
        'file' => UploadedFile::fake()->createWithContent('c.pdf', "%PDF-1.4\n% test\n"),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

    signIn($agent)->getJson("/api/v1/documents/{$id}")->assertJsonPath('data.keywords', ['teck massif', 'livraison']);

    signIn($agent)->getJson('/api/v1/search?q=livraison')->assertJsonPath('meta.total', 1);

    signIn($agent)->patchJson("/api/v1/documents/{$id}", ['keywords' => ['palettes']])->assertOk()->assertJsonPath('data.keywords', ['palettes']);
    signIn($agent)->getJson('/api/v1/search?q=livraison')->assertJsonPath('meta.total', 0);
    signIn($agent)->getJson('/api/v1/search?q=palettes')->assertJsonPath('meta.total', 1);
});
