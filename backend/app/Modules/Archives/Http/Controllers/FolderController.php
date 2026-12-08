<?php

namespace App\Modules\Archives\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Http\Resources\FolderResource;
use App\Modules\Archives\Models\Folder;
use Illuminate\Http\JsonResponse;

/** Fiche d'un dossier : visible si sa boîte l'est (PHY-003). */
class FolderController extends Controller
{
    public function show(Folder $folder): JsonResponse
    {
        $this->authorize('view', $folder->box);

        return (new FolderResource($folder->load(FolderResource::WITH)))->response();
    }
}
