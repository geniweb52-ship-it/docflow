<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Models\Upload;
use App\Modules\Identity\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Réception des fichiers déposés : envoi direct ou assemblage d'un envoi par morceaux,
 * empreinte SHA-256, type MIME détecté sur le contenu, rangement sous documents/AAAA/MM/.
 */
class DocumentFiles
{
    public function disk(): Filesystem
    {
        return Storage::disk((string) config('docflow.documents_disk'));
    }

    /** Format refusé : message d'erreur, sinon null. */
    public static function extensionError(string $filename): ?string
    {
        $extension = mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return in_array($extension, (array) config('docflow.uploads.allowed_extensions'), true)
            ? null
            : "Le format .{$extension} n’est pas autorisé.";
    }

    /** Taille effective d'un morceau : la configuration, bornée par les limites PHP du serveur. */
    public static function chunkSize(): int
    {
        $limit = min(self::iniBytes('upload_max_filesize'), self::iniBytes('post_max_size'));

        return max(256 * 1024, min((int) config('docflow.uploads.chunk_size'), $limit - 64 * 1024));
    }

    /**
     * Fichier de la requête : champ « file », ou « upload_id » d'un envoi par morceaux complet de cet utilisateur.
     *
     * @return array{path: string, name: string, cleanup: callable(): void}
     */
    public function receive(?UploadedFile $file, ?string $uploadId, ?string $originalName, User $user): array
    {
        if ($file !== null) {
            return ['path' => (string) $file->getRealPath(), 'name' => $file->getClientOriginalName(), 'cleanup' => fn () => null];
        }

        $upload = Upload::query()->whereKey((string) $uploadId)->where('user_id', $user->id)->first();
        if ($upload === null) {
            throw ValidationException::withMessages(['file' => 'Fichier manquant.']);
        }
        $chunkSize = self::chunkSize();
        $expected = (int) ceil($upload->size / $chunkSize);
        $local = Storage::disk('local');
        $target = tempnam(sys_get_temp_dir(), 'docflow');
        $out = fopen((string) $target, 'wb');
        for ($n = 0; $n < $expected; $n++) {
            $part = "{$upload->directory()}/{$n}";
            if (! $local->exists($part)) {
                fclose($out);
                throw ValidationException::withMessages(['file' => 'Envoi incomplet : relancez le dépôt.']);
            }
            stream_copy_to_stream($local->readStream($part), $out);
        }
        fclose($out);
        if (filesize((string) $target) !== $upload->size) {
            @unlink((string) $target);
            throw ValidationException::withMessages(['file' => 'Envoi incomplet : relancez le dépôt.']);
        }

        return [
            'path' => (string) $target,
            'name' => $originalName !== null && $originalName !== '' ? $originalName : $upload->filename,
            'cleanup' => function () use ($target, $upload, $local) {
                @unlink((string) $target);
                $local->deleteDirectory($upload->directory());
                $upload->delete();
            },
        ];
    }

    /** Range le fichier et crée la version courante du document (les précédentes ne le sont plus). */
    public function storeVersion(Document $document, string $path, string $originalName, string $comment, User $author): DocumentVersion
    {
        $sha256 = (string) hash_file('sha256', $path);
        $mime = (string) (mime_content_type($path) ?: 'application/octet-stream');
        $extension = mb_strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $stored = sprintf('documents/%s/%s.%s', now()->format('Y/m'), Str::uuid7(), $extension);

        $stream = fopen($path, 'rb');
        $this->disk()->writeStream($stored, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        $document->versions()->where('is_current', true)->update(['is_current' => false]);
        // Le texte OCR de l'ancienne version ne doit plus servir à retrouver le document
        $document->forceFill(['ocr_text' => null])->saveQuietly();

        return $document->versions()->create([
            'version_no' => (int) $document->versions()->max('version_no') + 1,
            'is_current' => true,
            'path' => $stored,
            'original_name' => Str::limit($originalName, 250, ''),
            'mime' => $mime,
            'size' => (int) filesize($path),
            'sha256' => $sha256,
            'comment' => $comment,
            'author_id' => $author->id,
            'av_status' => DocumentVersion::AV_PENDING,
            'ocr_status' => 'en_attente',
        ]);
    }

    private static function iniBytes(string $key): int
    {
        $value = trim((string) ini_get($key));
        if ($value === '' || $value === '0') {
            return PHP_INT_MAX;
        }
        $number = (int) $value;

        return match (mb_strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
