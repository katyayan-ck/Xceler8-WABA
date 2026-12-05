<?php

namespace App\Models\Utilities\KeyValue;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Services\Utils\KeywordMasterService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * A look-up keyword (code, keyword, recursive flag); its values are Keyvalue rows. Written through KeywordMasterService; audited (DEC-108).
 *
 * @property mixed $code
 * @property mixed $is_active
 * @property mixed $is_recursive
 * @property mixed $status
 */
class KeywordMaster extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log
    use CrudTrait, HasColumnTransformations, HasFactory;

    protected $table = 'xlr8_utils_keyword_master';

    /** Field rules and transformations live in the entity service (DEC-050/055). */
    protected string $entityService = KeywordMasterService::class;

    protected $fillable = [
        'code',
        'keyword',
        'description',
        'details',
        'extra_data',
        'status',
        'is_recursive',
        'is_active',
    ];

    protected $casts = [

        'is_active' => 'boolean',

        'is_recursive' => 'boolean',

        'extra_data' => 'array',

        'status' => 'integer',

    ];

    /** The keyword's values (by `keyword_code`). */
    public function keyvalues()
    {
        return $this->hasMany(Keyvalue::class, 'keyword_code', 'code');
    }

    /** Keywords whose values form a hierarchy. */
    public function scopeRecursive(Builder $query): Builder
    {
        return $query->where('is_recursive', true);
    }

    /** Flat keywords. */
    public function scopeNonRecursive(Builder $query): Builder
    {
        return $query->where('is_recursive', false);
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
