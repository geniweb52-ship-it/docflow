<?php

namespace App\Modules\Documents\Jobs;

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Services\Ocr;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * OCR d'une version saine (DIG-007), en file d'attente (conteneur worker) : un scan de plusieurs dizaines de pages
 * prend plusieurs minutes. Le texte de la version courante est recopié sur le document pour la recherche.
 * Un échec est journalisé et laisse le document consultable ; la commande documents:ocr --retry le relance.
 */
class RunDocumentOcr implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Pas de nouvelle tentative automatique : l'échec est enregistré, la relance est volontaire. */
    public int $tries = 1;

    public int $timeout = 1200;

    public function __construct(public readonly string $versionId) {}

    public function handle(Ocr $ocr, AuditLogger $audit): void
    {
        $version = DocumentVersion::query()->with('document')->find($this->versionId);
        if ($version === null || $version->av_status !== DocumentVersion::AV_CLEAN
            || ! in_array($version->ocr_status, [Ocr::STATUS_PENDING, Ocr::STATUS_FAILED], true)) {
            return;
        }
        if (! $ocr->enabled() || ! $ocr->applies($version->mime)) {
            $version->update(['ocr_status' => Ocr::STATUS_NOT_APPLICABLE]);

            return;
        }

        $document = $version->document;
        $disk = Storage::disk((string) config('docflow.documents_disk'));
        $derivative = "derivatives/{$document->id}/{$version->id}-pdfa.pdf";
        $version->update(['ocr_status' => Ocr::STATUS_RUNNING, 'ocr_error' => null]);

        try {
            $result = $ocr->extract($disk->path($version->path), $version->mime, $disk->path($derivative));
        } catch (RuntimeException $e) {
            $version->update(['ocr_status' => Ocr::STATUS_FAILED, 'ocr_error' => mb_substr($e->getMessage(), 0, 255), 'ocr_processed_at' => now()]);
            $audit->record('document.ocr', $document, AuditEvent::RESULT_FAILURE, context: ['version' => $version->version_no, 'erreur' => mb_substr($e->getMessage(), 0, 200)], system: true);

            return;
        }

        $version->update([
            'ocr_status' => Ocr::STATUS_DONE,
            'ocr_text' => $result['text'],
            'ocr_language' => $result['language'],
            'ocr_engine' => $result['engine'],
            'ocr_processed_at' => now(),
            'derivative_path' => $result['derivative'] ? $derivative : null,
        ]);
        if ($version->is_current) {
            $document->forceFill(['ocr_text' => $result['text']])->saveQuietly();
        }
        $audit->record('document.ocr', $document, context: [
            'version' => $version->version_no,
            'moteur' => $result['engine'],
            'caracteres' => mb_strlen($result['text']),
        ], system: true);
    }
}
