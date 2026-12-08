<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Models\Upload;
use App\Modules\Documents\Services\DocumentFiles;
use App\Modules\Identity\Models\User;
use App\Support\Http\Problem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Envoi par morceaux des gros fichiers : ouverture (nom, taille), puis un PUT par morceau.
 * Le dépôt (POST /documents ou /documents/{id}/versions) assemble les morceaux via upload_id.
 */
class UploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('document.create'), 403);
        $data = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1', 'max:'.(int) config('docflow.uploads.max_size')],
        ], ['size.max' => 'Fichier trop volumineux.']);
        if (($error = DocumentFiles::extensionError($data['filename'])) !== null) {
            return Problem::invalid(['file' => [$error]]);
        }
        /** @var User $user */
        $user = $request->user();
        $upload = Upload::query()->create(['user_id' => $user->id, 'filename' => $data['filename'], 'size' => $data['size']]);

        return response()->json(['data' => ['id' => $upload->id, 'chunk_size' => DocumentFiles::chunkSize()]], 201);
    }

    public function chunk(Request $request, Upload $upload, int $number): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('document.create') && $upload->user_id === $user->id, 403);

        $chunkSize = DocumentFiles::chunkSize();
        $count = (int) ceil($upload->size / $chunkSize);
        $body = $request->getContent();
        if ($number >= $count || strlen($body) === 0 || strlen($body) > $chunkSize) {
            return Problem::invalid(['file' => ['Morceau invalide.']]);
        }
        Storage::disk('local')->put("{$upload->directory()}/{$number}", $body);
        $upload->increment('chunks');

        return response()->noContent();
    }
}
