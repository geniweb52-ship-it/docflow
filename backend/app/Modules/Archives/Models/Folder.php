<?php

namespace App\Modules\Archives\Models;

use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Support\Models\HasAuthors;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Dossier classé dans une boîte (PHY-003). Il hérite du service et du périmètre de sa boîte.
 *
 * @property string $id
 * @property string $box_id
 * @property string $reference
 * @property string $title
 * @property string $dates_label
 * @property int|null $digitized_pages
 * @property string $status
 * @property string $confidentiality_level_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Box $box
 * @property-read ConfidentialityLevel $level
 */
class Folder extends Model
{
    use HasAuthors, HasUuids;

    protected $fillable = ['box_id', 'reference', 'title', 'dates_label', 'digitized_pages', 'status', 'confidentiality_level_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['digitized_pages' => 'integer'];
    }

    /** @return BelongsTo<Box, $this> */
    public function box(): BelongsTo
    {
        return $this->belongsTo(Box::class);
    }

    /** @return BelongsTo<ConfidentialityLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(ConfidentialityLevel::class, 'confidentiality_level_id');
    }

    /** Ex. DCS-DOS-2026-000845. */
    public static function referenceFor(int $year, int $number): string
    {
        return sprintf('DCS-DOS-%d-%06d', $year, $number);
    }
}
