<?php

namespace App\Modules\Retention\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Élément d'une proposition : boîte ou document, avec référence, intitulé et service figés.
 *
 * @property string $id
 * @property string $disposal_id
 * @property string $object_type
 * @property string $object_id
 * @property string $reference
 * @property string $title
 * @property string $service
 * @property Carbon $due_at
 */
class DisposalItem extends Model
{
    use HasUuids;

    protected $fillable = ['disposal_id', 'object_type', 'object_id', 'reference', 'title', 'service', 'due_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['due_at' => 'date'];
    }

    /** @return BelongsTo<Disposal, $this> */
    public function disposal(): BelongsTo
    {
        return $this->belongsTo(Disposal::class);
    }
}
