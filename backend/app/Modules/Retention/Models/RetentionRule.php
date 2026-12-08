<?php

namespace App\Modules\Retention\Models;

use App\Modules\Classification\Models\DocumentType;
use App\Support\Models\HasAuthors;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Règle du référentiel de conservation (durée, évènement déclencheur, sort final).
 *
 * @property string $id
 * @property string $category
 * @property int $duration_months
 * @property string $trigger_event
 * @property string $final_disposition
 * @property string $approved_by
 * @property Carbon $approved_at
 */
class RetentionRule extends Model
{
    use HasAuthors, HasUuids;

    public const DISPOSITION_ELIMINATION = 'elimination';

    public const DISPOSITION_CONSERVATION = 'conservation';

    public const DISPOSITION_REVIEW = 'tri';

    protected $fillable = ['category', 'duration_months', 'trigger_event', 'final_disposition', 'approved_by', 'approved_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['duration_months' => 'integer', 'approved_at' => 'datetime'];
    }

    /** @return HasMany<DocumentType, $this> */
    public function documentTypes(): HasMany
    {
        return $this->hasMany(DocumentType::class);
    }

    /** Année d'échéance pour des archives closes l'année donnée (fin de durée, puis 31 décembre). */
    public function dueYear(int $closingYear): int
    {
        return $closingYear + intdiv($this->duration_months, 12) + 1;
    }

    /** Ex. « 10 ans après fin du contrat ». */
    public function durationLabel(): string
    {
        $years = intdiv($this->duration_months, 12);

        return $years.' ans après '.mb_strtolower($this->trigger_event);
    }
}
