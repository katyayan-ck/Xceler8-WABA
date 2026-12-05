<?php

namespace App\Models\Utilities\KeyValue;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Models\Traits\HasTreeStructure;
use App\Services\Utils\KeyvalueService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $id
 * @property string $keyword_code
 * @property string $code
 * @property string|null $value
 * @property bool $is_active
 * @property mixed $extra_data
 * @property mixed $level
 * @property mixed $parent_id
 * @property mixed $path
 * @property mixed $status
 */
class Keyvalue extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log
    use CrudTrait,
        HasColumnTransformations,
        HasFactory,
        HasTreeStructure;

    protected $table = 'xlr8_utils_keyvalue';

    /** Field rules and transformations live in the entity service (DEC-050/055). */
    protected string $entityService = KeyvalueService::class;

    protected $fillable = [
        'keyword_code',
        'code',
        'key',
        'value',
        'details',
        'parent_id',
        'level',
        'path',
        'extra_data',
        'status',
        'is_active',
    ];

    protected $casts = [
        'extra_data' => 'array',
        'level' => 'integer',
        'status' => 'integer',
        'is_active' => 'boolean',
    ];

    /** The keyword this value belongs to (by `keyword_code`). */
    public function keywordMaster()
    {
        return $this->belongsTo(KeywordMaster::class, 'keyword_code', 'code');
    }

    /** The parent value (hierarchical look-ups). */
    public function parent()
    {
        return $this->belongsTo(static::class, 'parent_id');
    }

    /** The child values. */
    public function children()
    {
        return $this->hasMany(static::class, 'parent_id');
    }

    /** Only active values. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Values of one keyword (code matched upper-case). */
    public function scopeForKeyword(Builder $query, string $keywordCode): Builder
    {
        return $query->where('keyword_code', strtoupper($keywordCode));
    }

    /** "Active" (1), "Inactive" (0) or "Unknown". */
    public function getStatusTextAttribute(): string
    {
        return match ($this->status) {

            1 => 'Active',

            0 => 'Inactive',

            default => 'Unknown'
        };
    }
}
