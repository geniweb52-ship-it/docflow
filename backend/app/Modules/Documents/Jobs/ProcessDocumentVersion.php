<?php

namespace App\Modules\Documents\Jobs;

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Services\Antivirus;
use App\Modules\Documents\Services\Ocr;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Traitement d'une version déposée (CDC §5.5) : analyse antivirus puis sortie de quarantaine
 * (brouillon) ou blocage si un virus est détecté. Un PDF ou une image sain part ensuite à l'OCR (RunDocumentOcr,
 * en file d'attente) si le moteur est activé ; sinon son statut OCR est « non applicable ».
 * Lancé après l'envoi de la réponse, pour ne pas faire attendre l'utilisateur.
 */
class ProcessDocumentVersion
{
    use Dispatchable;

    public function __construct(public readonly string $versionId) {}

    public function handle(Antivirus $antivirus, Ocr $ocr, AuditLogger $audit): void
    {
        $version = DocumentVersion::query()->with('document')->find($this->versionId);
        if ($version === null || $version->av_status !== DocumentVersion::AV_PENDING) {
            return;
        }
        $document = $version->document;
        $disk = Storage::disk((string) config('docflow.documents_disk'));

        try {
            $result = $antivirus->scan($disk->path($version->path));
        } catch (RuntimeException $e) {
            // Le fichier reste en quarantaine ; l'analyse sera relancée par l'exploitation
            report($e);
            $audit->record('document.scan', $document, AuditEvent::RESULT_FAILURE, context: ['version' => $version->version_no, 'erreur' => $e->getMessage()], system: true);

            return;
        }

        $runOcr = $result['clean'] && $ocr->enabled() && $ocr->applies($version->mime);
        $version->update([
            'av_status' => $result['clean'] ? DocumentVersion::AV_CLEAN : DocumentVersion::AV_INFECTED,
            'ocr_status' => $runOcr ? Ocr::STATUS_PENDING : Ocr::STATUS_NOT_APPLICABLE,
            'integrity_checked_at' => now(),
            'integrity_ok' => hash_file('sha256', $disk->path($version->path)) === $version->sha256,
        ]);
        if ($version->is_current && $document->status === Document::STATUS_QUARANTINE) {
            $document->forceFill(['status' => $result['clean'] ? Document::STATUS_DRAFT : Document::STATUS_BLOCKED])->saveQuietly();
        }
        $audit->record('document.scan', $document, $result['clean'] ? AuditEvent::RESULT_SUCCESS : AuditEvent::RESULT_FAILURE, context: [
            'version' => $version->version_no,
            'moteur' => $result['engine'],
            'resultat' => $result['clean'] ? 'aucun virus détecté' : "virus détecté : {$result['signature']}",
        ], system: true);

        if ($runOcr) {
            RunDocumentOcr::dispatch($version->id);
        }
    }
}
