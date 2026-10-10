<?php

namespace App\Models\Utilities;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A synonym mapping (entity type, alias → canonical value) used before matching imported values (SynonymService). */
class Synonym extends BaseModel
{
    use SoftDeletes;

    protected $table = 'xlr8_utils_synonyms';

    protected $fillable = [
        'entity_type',
        'canonical',
        'synonym',
        'is_active',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    // ── Scopes ───────────────────────────────────────────────────

    /** Only active synonyms. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Synonyms of one entity type. */
    public function scopeOfType(Builder $query, string $entityType): Builder
    {
        return $query->where('entity_type', $entityType);
    }

    /** Synonyms of one canonical value. */
    public function scopeCanonical(Builder $query, string $canonical): Builder
    {
        return $query->where('canonical', $canonical);
    }
}
