<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Audit\Services\AuditChainVerifier;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Services\DocumentFiles;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Export complet pour la réversibilité (CDC §4.13, REC-12) : toutes les données métier en CSV (UTF-8, virgule,
 * RFC 4180), tous les fichiers de toutes les versions, le texte OCR, les dérivés PDF/A et le journal d'audit,
 * avec un manifeste qui donne l'empreinte SHA-256 de chaque fichier produit. Lisible sans DocFlow.
 *
 * Exclus : secrets (mots de passe, MFA, jetons, sessions), files d'attente, caches et colonnes techniques
 * internes (chemins de stockage, index plein texte).
 */
class ReversibilityExport
{
    /** Tables exportées, dans l'ordre logique de lecture (référentiels, physique, numérique, conservation, accès, audit). */
    public const TABLES = [
        'services', 'confidentiality_levels', 'classification_nodes', 'document_types', 'retention_rules',
        'locations', 'boxes', 'folders', 'box_incidents', 'movements', 'loans', 'inventories', 'inventory_findings',
        'documents', 'document_versions', 'document_relations', 'document_comments', 'document_shares',
        'import_batches', 'import_batch_items',
        'disposals', 'disposal_items', 'disposal_approvals',
        'users', 'user_scopes', 'roles', 'model_has_roles',
        'audit_events',
    ];

    /** Colonnes jamais exportées : secrets, chemins internes, index, texte exporté à part. */
    public const EXCLUDED_COLUMNS = [
        'users' => ['password', 'remember_token', 'mfa_secret', 'mfa_last_timestep'],
        'documents' => ['search_vector', 'ocr_text'],
        'document_versions' => ['path', 'derivative_path', 'ocr_text'],
    ];

    /** Ordre de lecture stable quand la table a une colonne évidente pour cela. */
    private const ORDER = ['audit_events' => 'seq'];

    /** @var array<string, array{size: int, sha256: string}> */
    private array $manifest = [];

    public function __construct(private readonly DocumentFiles $files, private readonly AuditChainVerifier $verifier) {}

    /**
     * Écrit l'export dans $directory (créé, doit être vide) et renvoie le résumé du manifeste.
     *
     * @param  (callable(string): void)|null  $progress
     * @return array<string, mixed>
     */
    public function run(string $directory, ?callable $progress = null): array
    {
        $directory = rtrim($directory, '/\\');
        if (is_dir($directory) && count(scandir($directory) ?: []) > 2) {
            throw new RuntimeException("Le dossier « {$directory} » n’est pas vide.");
        }
        if (! is_dir($directory) && ! mkdir($directory, 0750, true)) {
            throw new RuntimeException("Impossible de créer le dossier « {$directory} ».");
        }
        $this->manifest = [];
        $say = $progress ?? fn (string $m) => null;

        $counts = [];
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $say("Table {$table}…");
            $counts[$table] = $this->table($directory, $table);
        }

        $say('Fichiers des documents…');
        $files = $this->documentFiles($directory);

        $chain = $this->verifier->verify();
        $summary = [
            'format' => 'DocFlow — export de réversibilité',
            'version' => 1,
            'generated_at' => Carbon::now()->toIso8601ZuluString(),
            'application' => config('app.name'),
            'tables' => $counts,
            'files' => $files,
            'audit_chain' => ['valid' => $chain['valid'], 'checked' => $chain['checked']],
        ];
        $this->write($directory, 'LISEZMOI.txt', $this->readme($summary));
        $this->write($directory, 'resume.json', (string) json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        // Le manifeste couvre tous les fichiers produits, sauf lui-même
        ksort($this->manifest);
        file_put_contents($directory.'/manifeste-sha256.json', json_encode($this->manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $lines = array_map(fn (string $path, array $f) => "{$f['sha256']}  {$path}", array_keys($this->manifest), $this->manifest);
        file_put_contents($directory.'/SHA256SUMS', implode("\n", $lines)."\n");

        return $summary + ['manifest_entries' => count($this->manifest)];
    }

    /** Exporte une table en CSV et renvoie le nombre de lignes. */
    private function table(string $directory, string $table): int
    {
        $excluded = self::EXCLUDED_COLUMNS[$table] ?? [];
        $columns = array_values(array_diff(Schema::getColumnListing($table), $excluded));
        $relative = "donnees/{$table}.csv";
        @mkdir($directory.'/donnees', 0750, true);
        $out = fopen($directory.'/'.$relative, 'w');
        if ($out === false) {
            throw new RuntimeException("Écriture impossible : {$relative}");
        }
        fputcsv($out, $columns, ',', '"', '');

        $query = DB::table($table)->select($columns);
        $order = self::ORDER[$table] ?? (in_array('created_at', $columns, true) ? 'created_at' : null);
        if ($order !== null) {
            $query->orderBy($order);
        }
        if (in_array('id', $columns, true)) {
            $query->orderBy('id');
        }
        $rows = 0;
        foreach ($query->cursor() as $row) {
            $values = [];
            foreach ($columns as $column) {
                $v = $row->{$column};
                $values[] = is_bool($v) ? ($v ? 'true' : 'false') : ($v === null ? '' : (string) $v);
            }
            fputcsv($out, $values, ',', '"', '');
            $rows++;
        }
        fclose($out);
        $this->track($directory, $relative);

        return $rows;
    }

    /**
     * Copie chaque version (original, dérivé PDF/A, texte OCR) et contrôle son empreinte au passage.
     *
     * @return array{versions: int, copied: int, missing: int, mismatched: int}
     */
    private function documentFiles(string $directory): array
    {
        $index = fopen($directory.'/fichiers.csv', 'w');
        if ($index === false) {
            throw new RuntimeException('Écriture impossible : fichiers.csv');
        }
        fputcsv($index, ['document_reference', 'version_id', 'version_no', 'nature', 'chemin', 'sha256_enregistre', 'sha256_calcule', 'conforme'], ',', '"', '');
        $disk = $this->files->disk();
        $stats = ['versions' => 0, 'copied' => 0, 'missing' => 0, 'mismatched' => 0];

        $versions = DocumentVersion::query()->with('document:id,reference')->orderBy('document_id')->orderBy('version_no')->lazy(200);
        foreach ($versions as $v) {
            $stats['versions']++;
            $ref = $this->safe($v->document->reference);
            $base = "fichiers/{$ref}/v{$v->version_no}";

            $copied = $this->copy($disk, $v->path, $directory, "{$base}_".$this->safe($v->original_name));
            $ok = $copied !== null && hash_equals($v->sha256, $copied);
            $stats[$copied === null ? 'missing' : ($ok ? 'copied' : 'mismatched')]++;
            fputcsv($index, [$v->document->reference, $v->id, $v->version_no, 'original', $copied !== null ? "{$base}_".$this->safe($v->original_name) : '', $v->sha256, $copied ?? '', $ok ? 'oui' : 'non'], ',', '"', '');

            if ($v->derivative_path !== null) {
                $hash = $this->copy($disk, $v->derivative_path, $directory, "{$base}_pdfa.pdf");
                fputcsv($index, [$v->document->reference, $v->id, $v->version_no, 'derive_pdfa', $hash !== null ? "{$base}_pdfa.pdf" : '', '', $hash ?? '', $hash !== null ? 'oui' : 'non'], ',', '"', '');
            }
            if ($v->ocr_text !== null && $v->ocr_text !== '') {
                $this->write($directory, "texte-ocr/{$ref}/v{$v->version_no}.txt", $v->ocr_text);
            }
        }
        fclose($index);
        $this->track($directory, 'fichiers.csv');

        return $stats;
    }

    /** Copie en flux depuis le stockage et renvoie l'empreinte SHA-256 calculée, ou null si le fichier manque. */
    private function copy(Filesystem $disk, string $source, string $directory, string $relative): ?string
    {
        if (! $disk->exists($source)) {
            return null;
        }
        $in = $disk->readStream($source);
        if (! is_resource($in)) {
            return null;
        }
        @mkdir(dirname($directory.'/'.$relative), 0750, true);
        $out = fopen($directory.'/'.$relative, 'w');
        if ($out === false) {
            throw new RuntimeException("Écriture impossible : {$relative}");
        }
        $ctx = hash_init('sha256');
        $size = 0;
        while (! feof($in)) {
            $chunk = fread($in, 1024 * 1024);
            if ($chunk === false) {
                break;
            }
            hash_update($ctx, $chunk);
            fwrite($out, $chunk);
            $size += strlen($chunk);
        }
        fclose($in);
        fclose($out);
        $hash = hash_final($ctx);
        $this->manifest[$relative] = ['size' => $size, 'sha256' => $hash];

        return $hash;
    }

    private function write(string $directory, string $relative, string $content): void
    {
        @mkdir(dirname($directory.'/'.$relative), 0750, true);
        file_put_contents($directory.'/'.$relative, $content);
        $this->manifest[$relative] = ['size' => strlen($content), 'sha256' => hash('sha256', $content)];
    }

    private function track(string $directory, string $relative): void
    {
        $path = $directory.'/'.$relative;
        $this->manifest[$relative] = ['size' => (int) filesize($path), 'sha256' => (string) hash_file('sha256', $path)];
    }

    /** Nom de fichier sûr sur tous les systèmes, extension conservée. */
    private function safe(string $name): string
    {
        $name = Str::ascii($name);
        $name = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);

        return trim(substr($name, 0, 120), '._') ?: 'fichier';
    }

    /** @param  array<string, mixed>  $summary */
    private function readme(array $summary): string
    {
        $tables = implode("\n", array_map(fn (string $t, int $n) => sprintf('  donnees/%-24s %d ligne(s)', $t.'.csv', $n), array_keys($summary['tables']), $summary['tables']));
        $f = $summary['files'];
        $chain = $summary['audit_chain']['valid'] ? 'intègre' : 'ROMPUE — voir audit:verify';

        return <<<TXT
        DocFlow — export de réversibilité
        Produit le {$summary['generated_at']} (UTC).

        Contenu
        - donnees/*.csv : une table par fichier, UTF-8, séparateur virgule, guillemets doubles (RFC 4180),
          première ligne = noms des colonnes. Les identifiants (UUID) relient les tables entre elles.
        {$tables}
        - fichiers/<référence du document>/v<n>_<nom d'origine> : chaque version déposée, à l'identique.
          v<n>_pdfa.pdf : copie PDF/A produite par l'OCR, quand elle existe.
        - fichiers.csv : index des fichiers, avec l'empreinte SHA-256 enregistrée au dépôt et celle recalculée ici.
          Versions : {$f['versions']} · copiées et conformes : {$f['copied']} · absentes : {$f['missing']} · empreinte divergente : {$f['mismatched']}.
        - texte-ocr/<référence>/v<n>.txt : texte reconnu, indicatif (seul le fichier fait foi).
        - donnees/audit_events.csv : journal d'audit complet ; chaque ligne porte l'empreinte de la précédente
          (colonnes prev_hash et hash). Chaîne vérifiée à l'export : {$chain} ({$summary['audit_chain']['checked']} évènements).
        - manifeste-sha256.json et SHA256SUMS : taille et empreinte de chaque fichier de l'export.
          Contrôle sous Linux : sha256sum -c SHA256SUMS

        Non exportés : mots de passe, secrets MFA, jetons et sessions, files d'attente, caches.
        TXT;
    }
}
