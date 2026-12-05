<?php

namespace App\Models\Vehicle\Pricing;

use App\Models\BaseModel;
use App\Services\Vehicle\Pricing\SheetHeaderRecordService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $id
 * @property string $sheet_code
 * @property string $field_code
 * @property string $label
 * @property list<string>|null $aliases
 * @property string|null $data_type
 * @property bool $is_required
 * @property int $sort_order
 * @property bool $is_active
 */
class SheetHeader extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-212: edits on Utilities → Workbook headers show in the audit log
    use SoftDeletes;

    protected string $entityService = SheetHeaderRecordService::class;

    protected $table = 'xlr8_vehicle_pricing_sheet_headers';

    protected $fillable = [
        'sheet_code',
        'field_code',
        'label',
        'aliases',
        'data_type',
        'is_required',
        'sort_order',
        'is_active',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'aliases' => 'array',
        'is_required' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    // ── Scopes ───────────────────────────────────────────────────

    /** Only active header mappings. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Header mappings of one sheet (code upper-cased). */
    public function scopeForSheet(Builder $query, string $sheetCode): Builder
    {
        return $query->where('sheet_code', strtoupper(trim($sheetCode)));
    }

    /** In sheet order. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    // ── Helpers ──────────────────────────────────────────────────

    /**
     * All labels that map to this field (primary + aliases).
     */
    public function allLabels(): array
    {
        $labels = [mb_strtolower(trim((string) $this->label))];
        foreach ((array) $this->aliases as $alias) {
            $alias = mb_strtolower(trim((string) $alias));
            if ($alias !== '') {
                $labels[] = $alias;
            }
        }

        return array_values(array_unique($labels));
    }
}
