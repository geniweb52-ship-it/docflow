<?php

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Organization\Models\Service;
use Database\Seeders\DemoDocumentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoDocumentSeeder::class);
    $this->out = storage_path('framework/testing/export-'.uniqid());
});

afterEach(function () {
    File::deleteDirectory($this->out);
    File::delete($this->out.'.zip');
});

it('exporte données, fichiers et journal avec un manifeste d’empreintes, sans aucun secret', function () {
    $agent = makeUser(['agent']);
    $content = "%PDF-1.4\n% contrat de teck\n";
    $id = signIn($agent)->post('/api/v1/documents', [
        'title' => 'Contrat de fourniture',
        'document_type_id' => DocumentType::query()->where('code', 'CTR')->value('id'),
        'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'confidentiality' => 'interne',
        'date' => '2026-03-02',
        'metadata' => ['cocontractant' => 'Bois du Sahel', 'date_signature' => '2026-03-01'],
        'file' => UploadedFile::fake()->createWithContent('Contrat été.pdf', $content),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $reference = signIn($agent)->getJson("/api/v1/documents/{$id}")->json('data.reference');
    DocumentVersion::query()->where('document_id', $id)->update(['ocr_text' => 'Texte reconnu du contrat']);

    $this->artisan('docflow:export', ['dossier' => $this->out])->assertSuccessful();

    // Fichier d'origine copié à l'identique, contrôlé et indexé
    $copy = "{$this->out}/fichiers/{$reference}/v1_Contrat_ete.pdf";
    expect(file_get_contents($copy))->toBe($content)
        ->and(file_get_contents("{$this->out}/fichiers.csv"))->toContain(",original,fichiers/{$reference}/v1_Contrat_ete.pdf,".hash('sha256', $content).','.hash('sha256', $content).',oui')
        ->and(file_get_contents("{$this->out}/texte-ocr/{$reference}/v1.txt"))->toBe('Texte reconnu du contrat');

    // Données : une table par CSV, sans secret ni chemin interne
    $users = file_get_contents("{$this->out}/donnees/users.csv");
    $versions = file_get_contents("{$this->out}/donnees/document_versions.csv");
    expect(str_getcsv(strtok($users, "\n"), ',', '"', ''))->not->toContain('password')->not->toContain('mfa_secret')->not->toContain('remember_token')->toContain('password_changed_at')
        ->and($users)->toContain($agent->username)
        ->and(str_getcsv(strtok($versions, "\n"), ',', '"', ''))->not->toContain('path')->not->toContain('ocr_text')
        ->and(file_get_contents("{$this->out}/donnees/documents.csv"))->toContain($reference)->not->toContain('search_vector')
        ->and(file_get_contents("{$this->out}/donnees/audit_events.csv"))->toContain('document.create');

    // Manifeste : chaque fichier produit, avec une empreinte juste
    $manifest = json_decode(file_get_contents("{$this->out}/manifeste-sha256.json"), true);
    expect($manifest)->toHaveKeys(['donnees/users.csv', "fichiers/{$reference}/v1_Contrat_ete.pdf", 'fichiers.csv', 'LISEZMOI.txt', 'resume.json']);
    foreach ($manifest as $path => $entry) {
        expect(hash_file('sha256', "{$this->out}/{$path}"))->toBe($entry['sha256']);
    }
    $summary = json_decode(file_get_contents("{$this->out}/resume.json"), true);
    expect($summary['files'])->toBe(['versions' => 1, 'copied' => 1, 'missing' => 0, 'mismatched' => 0])
        ->and($summary['audit_chain']['valid'])->toBeTrue();

    expect(AuditEvent::query()->where('action', 'export.reversibility')->exists())->toBeTrue();
});

it('signale un fichier absent, refuse un dossier non vide et produit une archive zip', function () {
    $agent = makeUser(['agent']);
    signIn($agent)->post('/api/v1/documents', [
        'title' => 'Contrat de fourniture',
        'document_type_id' => DocumentType::query()->where('code', 'CTR')->value('id'),
        'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'confidentiality' => 'interne',
        'date' => '2026-03-02',
        'metadata' => ['cocontractant' => 'Bois du Sahel', 'date_signature' => '2026-03-01'],
        'file' => UploadedFile::fake()->createWithContent('c.pdf', "%PDF-1.4\n"),
    ], ['Accept' => 'application/json'])->assertCreated();
    Storage::disk('local')->delete(DocumentVersion::query()->value('path'));

    File::ensureDirectoryExists($this->out);
    File::put("{$this->out}/autre.txt", 'x');
    $this->artisan('docflow:export', ['dossier' => $this->out])->expectsOutputToContain('n’est pas vide')->assertFailed();
    File::deleteDirectory($this->out);

    $this->artisan('docflow:export', ['dossier' => $this->out, '--zip' => true])
        ->expectsOutputToContain('1 fichier(s) absent(s)')
        ->assertSuccessful();
    expect(is_dir($this->out))->toBeFalse();
    $zip = new ZipArchive;
    expect($zip->open($this->out.'.zip'))->toBeTrue()
        ->and($zip->locateName('SHA256SUMS'))->not->toBeFalse()
        ->and($zip->locateName('donnees/documents.csv'))->not->toBeFalse();
    $zip->close();
});
