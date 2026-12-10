<?php

namespace App\Modules\Archives\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Http\Requests\UpdateFolderRequest;
use App\Modules\Archives\Http\Resources\FolderResource;
use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Folder;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** Fiche d'un dossier : visible si sa boîte l'est (PHY-003) ; modifiable par qui peut modifier sa boîte. */
class FolderController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function show(Folder $folder): JsonResponse
    {
        $this->authorize('view', $folder->box);

        return (new FolderResource($folder->load(FolderResource::WITH)))->response();
    }

    public function update(UpdateFolderRequest $request, Folder $folder): JsonResponse
    {
        abort_if($folder->box->status === Box::STATUS_DESTROYED, 409, 'Boîte éliminée : ses dossiers ne sont plus modifiables.');
        $data = $request->validated();
        $labels = ['title' => 'Intitulé', 'dates_label' => 'Dates'];

        DB::transaction(function () use ($folder, $data, $labels) {
            $folder->fill($data);
            $changes = [];
            foreach (array_keys($data) as $field) {
                if ($folder->isDirty($field)) {
                    $changes[$labels[$field]] = $folder->getOriginal($field).' → '.$folder->getAttribute($field);
                }
            }
            if ($changes === []) {
                return;
            }
            $folder->save();
            $this->audit->record('folder.update', $folder, context: $changes);
        });

        return (new FolderResource($folder->fresh()?->load(FolderResource::WITH)))->response();
    }
}
