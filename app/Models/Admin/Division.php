<?php

namespace App\Models\Admin;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Services\Org\DivisionService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Table: xlr8_admin_division
 * POST-MIGRATION: div_code and department_id DROPPED.
 * Uses dept_code (varchar 10) as code-based soft ref to xlr8_admin_department.code.
 *
 * @property mixed $dept_code
 * @property mixed $is_active
 * @property mixed $name
 */
class Division extends BaseModel implements Auditable, HasMedia
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log
    use CrudTrait,
        HasColumnTransformations,
        InteractsWithMedia,
        SoftDeletes;

    protected $table = 'xlr8_admin_division';

    protected $fillable = [
        'dept_code',
        'code',
        'name',
        'description',
        'is_active',
    ];

    /** Field formats, transforms and rules live in the entity service (DEC-050). */
    protected string $entityService = DivisionService::class;

    /** The inherited `documents` collection plus the division's single image. */
    public function registerMediaCollections(): void
    {
        parent::registerMediaCollections();

        $this->addMediaCollection('division_image')
            ->singleFile()
            ->acceptsMimeTypes([
                'image/jpeg',
                'image/png',
                'image/webp',
            ])
            ->useDisk('public');
    }

    protected $casts = ['is_active' => 'boolean'];

    /** Routes bind divisions by `code`. */
    public function getRouteKeyName(): string
    {
        return 'code';
    }

    // ── Relations ─────────────────────────────────────────────────────────────
    /** dept_code → xlr8_admin_department.code (Eloquent-only, no DB FK) */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'dept_code', 'code');
    }

    /** Employees with this as primary division: employee.primary_div_code → division.code */
    public function primaryEmployees(): HasMany
    {
        return $this->hasMany(Employee::class, 'primary_div_code', 'code');
    }

    /** DesigDeptTree nodes: desig_dept_tree.div_code → division.code — optional feature, off (setting `org.designation_tree`, DEC-200); unused while off */
    public function designationTree(): HasMany
    {
        return $this->hasMany(DesigDeptTree::class, 'div_code', 'code');
    }

    // ── Scopes ────────────────────────────────────────────────────────────────
    /** Divisions of one department (code matched upper-case). */
    public function scopeForDept($q, string $d)
    {
        return $q->where('dept_code', strtoupper(trim($d)));
    }

    // ── Mutators ──────────────────────────────────────────────────────────────
    /** Store the code trimmed and upper-case. */
    public function setCodeAttribute(string $v): void
    {
        $this->attributes['code'] = strtoupper(trim($v));
    }

    /** Store the department code trimmed and upper-case (null when empty). */
    public function setDeptCodeAttribute(?string $v): void
    {
        $this->attributes['dept_code'] = $v ? strtoupper(trim($v)) : null;
    }
}
