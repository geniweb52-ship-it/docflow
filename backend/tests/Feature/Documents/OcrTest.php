<?php

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Organization\Models\Service;
use Database\Seeders\DemoDocumentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoDocumentSeeder::class);
    config(['docflow.ocr.driver' => 'ocrmypdf']);
});

/** Dépose un fichier et renvoie l'identifiant du document (antivirus « none », file synchrone en test). */
function depositForOcr(string $name = 'scan.pdf', string $level = 'interne'): string
{
    return signIn(makeUser(['agent'], level: 'confidentiel'))->post('/api/v1/documents', [
        'title' => 'Procès-verbal de réception',
        'document_type_id' => DocumentType::query()->where('code', 'CTR')->value('id'),
        'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'confidentiality' => $level,
        'date' => '2026-03-02',
        'metadata' => ['cocontractant' => 'Bois du Sahel', 'date_signature' => '2026-03-01'],
        'file' => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n% DocFlow test\n"),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
}

it('lit le texte natif d’un PDF, l’indexe et le rend cherchable', function () {
    Process::fake([
        'pdftotext*' => Process::result("Réception des palettes de teck\nlivrées au magasin central"),
        'pdfinfo*' => Process::result("Title: test\nPages:          1\n"),
    ]);

    $id = depositForOcr();

    $version = Document::query()->findOrFail($id)->currentVersion;
    expect($version->ocr_status)->toBe('termine')
        ->and($version->ocr_engine)->toBe('Texte natif du PDF (pdftotext)')
        ->and($version->derivative_path)->toBeNull()
        ->and(Document::query()->findOrFail($id)->ocr_text)->toContain('palettes de teck');
    Process::assertNotRan(fn (PendingProcess $p) => str_contains(implode(' ', (array) $p->command), 'ocrmypdf'));

    $reader = makeUser(['agent']);
    signIn($reader)->getJson('/api/v1/search?q=teck')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
    signIn($reader)->getJson('/api/v1/search?q=teck&ocr=1')->assertJsonPath('meta.total', 1);
    signIn($reader)->getJson("/api/v1/documents/{$id}/ocr-text")->assertOk()
        ->assertJsonPath('data.status', 'termine')
        ->assertJsonPath('data.language', 'fra+eng');
    signIn($reader)->getJson("/api/v1/documents/{$id}")->assertJsonPath('data.current_file.ocr_status', 'termine');
});

it('passe un PDF scanné (sans texte) à ocrmypdf et garde le PDF/A comme dérivé séparé', function () {
    Process::fake([
        'pdftotext*' => Process::result(''),
        'pdfinfo*' => Process::result("Pages: 3\n"),
        'ocrmypdf*' => Process::result(''),
    ]);

    $id = depositForOcr();

    $version = Document::query()->findOrFail($id)->currentVersion;
    expect($version->ocr_status)->toBe('termine')
        ->and($version->ocr_engine)->toBe('ocrmypdf / Tesseract')
        ->and($version->derivative_path)->toBe("derivatives/{$id}/{$version->id}-pdfa.pdf")
        ->and($version->path)->not->toBe($version->derivative_path);
    Process::assertRan(fn (PendingProcess $p) => in_array('--sidecar', (array) $p->command, true) && in_array('fra+eng', (array) $p->command, true));
});

it('enregistre un échec d’OCR sans bloquer le document, puis le relance', function () {
    Process::fake([
        'pdftotext*' => Process::result('', 'tesseract absent', 127),
        'pdfinfo*' => Process::result('', 'tesseract absent', 127),
    ]);

    $id = depositForOcr();

    $version = Document::query()->findOrFail($id)->currentVersion;
    expect($version->ocr_status)->toBe('echec')
        ->and($version->ocr_error)->toContain('tesseract absent')
        ->and(Document::query()->findOrFail($id)->status)->toBe('brouillon')
        ->and(AuditEvent::query()->where('action', 'document.ocr')->where('result', AuditEvent::RESULT_FAILURE)->exists())->toBeTrue();

    Process::fake([
        'pdftotext*' => Process::result(str_repeat('texte retrouvé ', 10)),
        'pdfinfo*' => Process::result("Pages: 1\n"),
    ]);
    $this->artisan('documents:ocr --retry --sync')->assertSuccessful();
    expect($version->fresh()->ocr_status)->toBe('termine');
});

it('journalise la lecture du texte OCR d’un document confidentiel', function () {
    Process::fake([
        'pdftotext*' => Process::result(str_repeat('clause de confidentialité ', 5)),
        'pdfinfo*' => Process::result("Pages: 1\n"),
    ]);
    $id = depositForOcr(level: 'confidentiel');

    signIn(makeUser(['agent'], level: 'confidentiel'))->getJson("/api/v1/documents/{$id}/ocr-text")->assertOk();
    signIn(makeUser(['agent'], level: 'interne'))->getJson("/api/v1/documents/{$id}/ocr-text")->assertForbidden();
    expect(AuditEvent::query()->where('action', 'document.ocr_text')->count())->toBe(1);
});

it('ne lance pas l’OCR quand le moteur est désactivé ou le format bureautique', function () {
    Process::fake();
    config(['docflow.ocr.driver' => 'none']);
    $id = depositForOcr();
    expect(Document::query()->findOrFail($id)->currentVersion->ocr_status)->toBe('non_applicable');

    config(['docflow.ocr.driver' => 'ocrmypdf']);
    $version = DocumentVersion::query()->where('document_id', $id)->firstOrFail();
    $version->update(['mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    $this->artisan('documents:ocr --all')->assertSuccessful();
    Process::assertNothingRan();
});
