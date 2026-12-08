<?php

namespace App\Modules\Documents\Console;

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Notifications\IntegrityAlert;
use App\Modules\Documents\Services\DocumentFiles;
use App\Modules\Identity\Models\User;
use App\Modules\Notification\Support\Recipients;
use App\Modules\Retention\Services\RetentionSchedule;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Contrôle périodique d'intégrité (CDC §9.4, DIG-003) : recalcule l'empreinte SHA-256 de chaque fichier sain
 * et la compare à celle enregistrée au dépôt. Une divergence ou un fichier absent est journalisé et signalé
 * aux responsables qui voient le document ; elle apparaît aussi dans leurs tâches.
 */
class VerifyDocumentIntegrity extends Command
{
    protected $signature = 'documents:verify-integrity';

    protected $description = 'Vérifie l’empreinte SHA-256 des fichiers stockés et signale les altérations';

    public function handle(DocumentFiles $files, AuditLogger $audit): int
    {
        $disk = $files->disk();
        $recipients = Recipients::withPermission('audit.view')->filter(fn (User $u) => $u->can('document.view'));
        $checked = 0;
        $failures = 0;

        DocumentVersion::query()
            ->where('av_status', DocumentVersion::AV_CLEAN)
            ->whereHas('document', fn (Builder $q) => $q->where('status', '!=', RetentionSchedule::STATUS_DOCUMENT_ELIMINATED))
            ->with('document')
            ->chunkById(200, function (Collection $versions) use ($disk, $audit, $recipients, &$checked, &$failures) {
                /** @var DocumentVersion $version */
                foreach ($versions as $version) {
                    $checked++;
                    $intact = $this->hashOf($disk, $version->path) === $version->sha256;
                    $newlyBroken = ! $intact && $version->integrity_ok;
                    $version->update(['integrity_checked_at' => Carbon::now(), 'integrity_ok' => $intact]);
                    if ($intact) {
                        continue;
                    }
                    $failures++;
                    if ($newlyBroken) {
                        $audit->record('document.integrity', $version->document, AuditEvent::RESULT_FAILURE, context: ['version' => $version->version_no, 'resultat' => 'fichier absent ou empreinte divergente'], system: true);
                        foreach ($recipients as $user) {
                            if ($version->document->isVisibleTo($user)) {
                                $user->notify(new IntegrityAlert($version));
                            }
                        }
                    }
                }
            });

        $audit->record('document.integrity', 'document_version', $failures > 0 ? AuditEvent::RESULT_FAILURE : AuditEvent::RESULT_SUCCESS,
            context: ['fichiers' => $checked, 'anomalies' => $failures], objectReference: "{$checked} fichiers", system: true);

        if ($failures > 0) {
            $this->error("{$failures} anomalie(s) sur {$checked} fichier(s) vérifié(s).");

            return self::FAILURE;
        }
        $this->info("{$checked} fichier(s) vérifié(s), aucune anomalie.");

        return self::SUCCESS;
    }

    /** Empreinte calculée en flux (disque local comme stockage S3), ou null si le fichier est absent. */
    private function hashOf(Filesystem $disk, string $path): ?string
    {
        if (! $disk->exists($path)) {
            return null;
        }
        $stream = $disk->readStream($path);
        if (! is_resource($stream)) {
            return null;
        }
        $context = hash_init('sha256');
        hash_update_stream($context, $stream);
        fclose($stream);

        return hash_final($context);
    }
}
