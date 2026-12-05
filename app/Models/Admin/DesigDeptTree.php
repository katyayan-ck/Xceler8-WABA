<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table: xlr8_admin_desig_dept_tree
 *
 * Optional feature (DEC-200, owner 19-10): decided once at the initial setup (setting `org.designation_tree`, off). Nothing
 * reads this table while the feature is off; the reset empties it like other data.
 * All relations are Eloquent-only (no DB FKs).
 * desig_code → xlr8_admin_designation.code  (NOT desig_code — that was dropped from designation)
 * dept_code  → xlr8_admin_department.code
 * div_code   → xlr8_admin_division.code
 */
class DesigDeptTree extends Model
{
    use SoftDeletes;

    protected $table = 'xlr8_admin_desig_dept_tree';

    protected $fillable = [
        'tree_code', 'desig_code', 'dept_code', 'div_code',
        'reports_to_code', 'display_name', 'level', 'is_active',
        'created_by', 'updated_by', 'deleted_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'level' => 'integer',
    ];

    // ── Relations ─────────────────────────────────────────────────────────────
    /**
     * FIXED: second arg must be 'code' (owner key on Designation),
     * because desig_code column was DROPPED from xlr8_admin_designation.
     */
    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'desig_code', 'code');
    }

    /** The tree node's department (by code). */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'dept_code', 'code');
    }

    /** The tree node's division (by code). */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'div_code', 'code');
    }

    /** Self-ref via tree_code */
    public function reportsTo(): BelongsTo
    {
        return $this->belongsTo(static::class, 'reports_to_code', 'tree_code');
    }

    /** The tree nodes that report to this one (by `reports_to_code`). */
    public function directReports(): HasMany
    {
        return $this->hasMany(static::class, 'reports_to_code', 'tree_code');
    }

    // ── Scopes ────────────────────────────────────────────────────────────────
    /** Only active tree nodes. */
    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    /** Tree nodes of one department. */
    public function scopeByDept($q, string $d)
    {
        return $q->where('dept_code', $d);
    }

    /** Tree nodes of one designation. */
    public function scopeByDesig($q, string $d)
    {
        return $q->where('desig_code', $d);
    }

    /** Top nodes (reporting to no one). */
    public function scopeRoots($q)
    {
        return $q->whereNull('reports_to_code');
    }
}
