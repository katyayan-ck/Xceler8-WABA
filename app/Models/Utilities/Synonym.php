<?php

namespace App\Models\Utilities;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * A synonym mapping (entity type, alias → canonical value) used before matching imported values (SynonymService).
 *
 * @property mixed $canonical
 * @property mixed $deleted_by
 * @property mixed $synonym
 */
class Synonym extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-212: changes on Utilities → Synonyms show in the audit log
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
