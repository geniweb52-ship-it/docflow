<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Services\DocumentFiles;
use App\Modules\Identity\Models\User;
use App\Modules\Retention\Services\RetentionSchedule;
use App\Support\Http\Problem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Accès aux fichiers (CDC §6.3) : l'API vérifie droits et quarantaine puis délivre une URL signée
 * valable 5 minutes ; le contenu n'est servi que sur présentation de cette signature.
 */
class FileController extends Controller
{
    private const TTL_MINUTES = 5;

    public function __construct(private readonly AuditLogger $audit, private readonly DocumentFiles $files) {}

    public function link(Request $request, DocumentVersion $version, string $mode): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $document = $version->document;
        abort_unless($user->can('document.view'), 403);
        // Un partage (GED-005) permet l'aperçu seulement : le téléchargement reste réservé au périmètre
        $inScope = $document->isVisibleTo($user);
        abort_unless($inScope || ($mode !== 'download' && $document->isSharedWith($user)), 403);
        abort_if($mode === 'download' && ! $user->can('document.download'), 403);
        if ($document->status === RetentionSchedule::STATUS_DOCUMENT_ELIMINATED) {
            return Problem::response(410, 'Document éliminé', 'Ce document a été éliminé : son fichier a été détruit.');
        }
        if ($version->av_status !== DocumentVersion::AV_CLEAN) {
            return Problem::response(409, 'Fichier en quarantaine', $version->av_status === DocumentVersion::AV_INFECTED
                ? 'Un virus a été détecté dans ce fichier : il est bloqué.'
                : 'Le fichier est en cours d’analyse antivirus.');
        }
        if ($mode === 'download') {
            $this->audit->record('document.download', $document, context: ['version' => $version->version_no]);
        }

        $expires = now()->addMinutes(self::TTL_MINUTES);
        $url = URL::temporarySignedRoute('files.content', $expires, ['version' => $version->id, 'mode' => $mode], absolute: false);

        return response()->json(['data' => ['url' => $url, 'expires_at' => $expires->toIso8601ZuluString(), 'mime' => $version->mime]]);
    }

    /** Contenu du fichier, servi sur URL signée (middleware signed:relative). */
    public function content(DocumentVersion $version, string $mode): StreamedResponse
    {
        abort_if($version->av_status !== DocumentVersion::AV_CLEAN, 403);
        $disposition = $mode === 'download' ? 'attachment' : 'inline';

        return $this->files->disk()->response($version->path, $version->original_name, [
            'Content-Type' => $version->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $disposition);
    }
}
