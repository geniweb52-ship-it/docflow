<?php

namespace App\Modules\Reporting\Console;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Reporting\Services\ReversibilityExport;
use Illuminate\Console\Command;
use RuntimeException;
use ZipArchive;

/**
 * Export complet pour la réversibilité (CDC §4.13) : données, fichiers, texte OCR et journal d'audit, avec
 * manifeste d'empreintes. Lancé sur le serveur (volumes trop gros pour un téléchargement web) et journalisé.
 */
class ExportReversibility extends Command
{
    protected $signature = 'docflow:export {dossier : dossier de destination, vide ou inexistant} {--zip : produit aussi une archive .zip et retire le dossier}';

    protected $description = 'Export complet de réversibilité (données, fichiers, OCR, journal d’audit) avec empreintes SHA-256';

    public function handle(ReversibilityExport $export, AuditLogger $audit): int
    {
        $directory = (string) $this->argument('dossier');
        try {
            $summary = $export->run($directory, fn (string $m) => $this->line("  {$m}"));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $target = $directory;
        if ($this->option('zip')) {
            $target = rtrim($directory, '/\\').'.zip';
            $this->zip($directory, $target);
            $this->line("  Archive : {$target}");
        }

        $files = $summary['files'];
        $audit->record('export.reversibility', 'report', context: [
            'destination' => $target,
            'versions' => $files['versions'],
            'fichiers_absents' => $files['missing'],
            'empreintes_divergentes' => $files['mismatched'],
            'chaine_audit' => $summary['audit_chain']['valid'] ? 'intègre' : 'rompue',
        ], actorLabel: 'console', objectReference: 'réversibilité', system: true);

        $this->info("Export terminé : {$summary['manifest_entries']} fichiers, {$files['versions']} versions de documents.");
        if ($files['missing'] > 0 || $files['mismatched'] > 0) {
            $this->warn("Attention : {$files['missing']} fichier(s) absent(s) et {$files['mismatched']} empreinte(s) divergente(s) — voir fichiers.csv.");
        }
        if (! $summary['audit_chain']['valid']) {
            $this->warn('Attention : la chaîne du journal d’audit est rompue (php artisan audit:verify).');
        }

        return self::SUCCESS;
    }

    private function zip(string $directory, string $target): void
    {
        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException("Impossible de créer « {$target} » (existe-t-il déjà ?).");
        }
        $root = realpath($directory) ?: $directory;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            /** @var \SplFileInfo $file */
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $zip->addFile($file->getPathname(), $relative);
        }
        $zip->close();

        // Le dossier n'est retiré qu'une fois l'archive fermée
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            /** @var \SplFileInfo $entry */
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($root);
    }
}
