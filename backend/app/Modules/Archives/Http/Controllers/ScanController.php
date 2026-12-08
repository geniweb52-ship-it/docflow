<?php

namespace App\Modules\Archives\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Models\Location;
use App\Modules\Archives\Services\LocationTree;
use App\Modules\Identity\Models\User;
use App\Support\Http\Problem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Résolution d'un code scanné (PHY-004) : boîte, dossier ou tablette (étiquette « LOC-… »).
 * Un code inconnu et un code hors périmètre donnent la même réponse.
 */
class ScanController extends Controller
{
    public function __invoke(Request $request, string $code): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $code = mb_strtoupper(trim($code));
        $tree = app(LocationTree::class);

        $box = Box::query()->where('reference', $code)->first();
        if ($box !== null && $user->can('view', $box)) {
            return $this->resolved('box', $box->id, $box->reference, $box->title, $tree->pathLabel($box->location_id));
        }

        $folder = Folder::query()->with('box')->where('reference', $code)->first();
        if ($folder !== null && $user->can('view', $folder->box)) {
            return $this->resolved('folder', $folder->id, $folder->reference, $folder->title, $tree->pathLabel($folder->box->location_id));
        }

        $shelf = Location::query()->where('type', Location::TYPE_SHELF)->where('code', preg_replace('/^LOC-/', '', $code))->first();
        if ($shelf !== null) {
            return $this->resolved('location', $shelf->id, $shelf->code, $tree->pathLabel($shelf->id));
        }

        return Problem::response(403, 'Accès non autorisé', 'Code inconnu ou hors de votre périmètre.');
    }

    private function resolved(string $type, string $id, string $reference, string $label, ?string $locationLabel = null): JsonResponse
    {
        return response()->json(['data' => array_filter(
            ['type' => $type, 'id' => $id, 'reference' => $reference, 'label' => $label, 'location_label' => $locationLabel],
            fn ($v) => $v !== null,
        )]);
    }
}
