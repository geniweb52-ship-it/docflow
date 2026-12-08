<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classification\Models\ClassificationNode;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Services\DocumentFiles;
use App\Modules\Organization\Models\Service;
use Illuminate\Http\JsonResponse;

/**
 * Référentiels en lecture pour tout utilisateur connecté (listes déroulantes, CDC §5.3).
 * Les éléments désactivés restent listés (filtres, fiches existantes) avec `active: false` ;
 * les formulaires de saisie ne proposent que les éléments actifs. Administration : ReferentialAdminController.
 */
class ReferentialController extends Controller
{
    public function services(): JsonResponse
    {
        $services = Service::query()->withCount('users')->orderBy('name')->get()
            ->map(fn (Service $s) => self::service($s));

        return response()->json(['data' => $services->values()]);
    }

    public function confidentialityLevels(): JsonResponse
    {
        $levels = ConfidentialityLevel::query()->orderBy('rank')->get()
            ->map(fn (ConfidentialityLevel $l) => [
                'code' => $l->code,
                'label' => $l->label,
                'rank' => $l->rank,
                'description' => $l->description,
            ]);

        return response()->json(['data' => $levels->values()]);
    }

    public function documentTypes(): JsonResponse
    {
        $types = DocumentType::query()->with('retentionRule')->orderBy('label')->get()
            ->map(fn (DocumentType $t) => self::documentType($t));

        return response()->json(['data' => $types->values()]);
    }

    public function classification(): JsonResponse
    {
        $nodes = ClassificationNode::query()->orderBy('code')->get()
            ->map(fn (ClassificationNode $n) => self::classificationNode($n));

        return response()->json(['data' => $nodes->values()]);
    }

    /** Formats, taille maximale et taille des morceaux d'envoi (bornée par la configuration PHP du serveur). */
    public function uploadConfig(): JsonResponse
    {
        return response()->json(['data' => [
            'allowed_extensions' => config('docflow.uploads.allowed_extensions'),
            'max_size' => (int) config('docflow.uploads.max_size'),
            'chunk_size' => DocumentFiles::chunkSize(),
        ]]);
    }

    /** @return array{id: string, code: string, name: string, direction: string, active: bool, users_count: int} */
    public static function service(Service $s): array
    {
        return [
            'id' => $s->id,
            'code' => $s->code,
            'name' => $s->name,
            'direction' => $s->direction,
            'active' => $s->active,
            'users_count' => (int) ($s->getAttributes()['users_count'] ?? $s->users()->count()),
        ];
    }

    /** @return array{id: string, code: string, label: string, required_fields: list<array{key: string, label: string, type: string}>, retention_rule: string, active: bool} */
    public static function documentType(DocumentType $t): array
    {
        return [
            'id' => $t->id,
            'code' => $t->code,
            'label' => $t->label,
            'required_fields' => $t->required_fields,
            'retention_rule' => $t->retentionRule->category ?? '—',
            'active' => $t->active,
        ];
    }

    /** @return array{id: string, parent_id: string|null, code: string, label: string, version: int, active: bool} */
    public static function classificationNode(ClassificationNode $n): array
    {
        return [
            'id' => $n->id,
            'parent_id' => $n->parent_id,
            'code' => $n->code,
            'label' => $n->label,
            'version' => $n->version,
            'active' => $n->active,
        ];
    }
}
