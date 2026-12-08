<?php

namespace App\Modules\Documents\Models;

use App\Support\Models\HasAuthors;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Relation orientée entre deux documents (GED-004) : « source est {type} de cible ».
 * Chaque type a un libellé vu depuis la source et un libellé vu depuis la cible.
 *
 * @property string $id
 * @property string $source_id
 * @property string $target_id
 * @property string $type
 * @property string|null $created_by
 * @property-read Document $source
 * @property-read Document $target
 */
class DocumentRelation extends Model
{
    use HasAuthors, HasUuids;

    /** @var array<string, array{from: string, to: string}> type => [libellé depuis la source, libellé depuis la cible] */
    public const TYPES = [
        'annexe' => ['from' => 'Annexe de', 'to' => 'A pour annexe'],
        'piece_justificative' => ['from' => 'Pièce justificative de', 'to' => 'Justifié par'],
        'avenant' => ['from' => 'Avenant à', 'to' => 'Modifié par l’avenant'],
        'reponse' => ['from' => 'Réponse à', 'to' => 'A pour réponse'],
        'remplace' => ['from' => 'Remplace', 'to' => 'Remplacé par'],
        'voir_aussi' => ['from' => 'Voir aussi', 'to' => 'Voir aussi'],
    ];

    protected $fillable = ['source_id', 'target_id', 'type'];

    /** @return BelongsTo<Document, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'source_id');
    }

    /** @return BelongsTo<Document, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'target_id');
    }

    public static function label(string $type, string $direction): string
    {
        return self::TYPES[$type][$direction] ?? $type;
    }
}
