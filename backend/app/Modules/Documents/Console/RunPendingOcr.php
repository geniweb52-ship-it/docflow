<?php

namespace App\Modules\Documents\Console;

use App\Modules\Documents\Jobs\RunDocumentOcr;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Services\Ocr;
use Illuminate\Console\Command;

/**
 * Met en file l'OCR des versions saines qui l'attendent (DIG-007) : fichiers déposés avant l'activation du moteur
 * (--all reprend aussi les « non applicable » de type PDF ou image) ou en échec (--retry).
 */
class RunPendingOcr extends Command
{
    protected $signature = 'documents:ocr {--retry : relance aussi les OCR en échec} {--all : reprend aussi les PDF et images marqués « non applicable »} {--sync : traite immédiatement, sans file d’attente}';

    protected $description = 'Lance l’OCR des documents qui l’attendent';

    public function handle(Ocr $ocr): int
    {
        if (! $ocr->enabled()) {
            $this->error('OCR désactivé : définissez DOCFLOW_OCR_DRIVER=ocrmypdf.');

            return self::FAILURE;
        }

        $statuses = [Ocr::STATUS_PENDING];
        if ($this->option('retry')) {
            $statuses[] = Ocr::STATUS_FAILED;
        }
        if ($this->option('all')) {
            $statuses[] = Ocr::STATUS_NOT_APPLICABLE;
        }

        $count = 0;
        DocumentVersion::query()
            ->where('av_status', DocumentVersion::AV_CLEAN)
            ->whereIn('ocr_status', $statuses)
            ->whereIn('mime', ['application/pdf', 'image/jpeg', 'image/png', 'image/tiff'])
            ->orderBy('created_at')
            ->each(function (DocumentVersion $version) use (&$count) {
                // Le job ne traite que « en attente » ou « échec »
                if ($version->ocr_status === Ocr::STATUS_NOT_APPLICABLE) {
                    $version->update(['ocr_status' => Ocr::STATUS_PENDING]);
                }
                $this->option('sync') ? RunDocumentOcr::dispatchSync($version->id) : RunDocumentOcr::dispatch($version->id);
                $count++;
            });

        $this->info($this->option('sync') ? "{$count} version(s) traitée(s)." : "{$count} version(s) mise(s) en file d’attente.");

        return self::SUCCESS;
    }
}
