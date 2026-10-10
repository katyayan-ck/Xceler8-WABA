<?php

namespace App\Models\Admin;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Services\Org\DepartmentService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Table: xlr8_admin_department
 * POST-MIGRATION: dept_code dropped. Only `code` is authoritative.
 * cross-table refs: employee.primary_dept_code, division.dept_code → department.code
 */
class Department extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log
    use CrudTrait, HasColumnTransformations, InteractsWithMedia, SoftDeletes;

    protected $table = 'xlr8_admin_department';

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active',
    ];

    /** Field formats, transforms and rules live in the entity service (DEC-050). */
    protected string $entityService = DepartmentService::class;

    /** The inherited `documents` collection plus the department's single image. */
    public function registerMediaCollections(): void
    {
        parent::registerMediaCollections();

        $this->addMediaCollection('department_image')
            ->singleFile()
            ->acceptsMimeTypes([
                'image/jpeg',
                'image/png',
                'image/webp',
            ])
            ->useDisk('public');
    }

    protected $casts = ['is_active' => 'boolean'];

    /** Routes bind departments by `code`. */
    public function getRouteKeyName(): string
    {
        return 'code';
    }

    // public function branch(): BelongsTo
    // {
    //     return $this->belongsTo(
    //         Branch::class,
    //         'branch_code',   // department column
    //         'branch_code'    // branch table column
    //     );
    // }

    // ── Relations ─────────────────────────────────────────────────────────────
    /** Head employee: head_code → employee.code */
    // public function head(): BelongsTo
    // {
    //     return $this->belongsTo(Employee::class, 'head_code', 'code');
    // }

    /** Parent department (id-based — schema uses integer FK) */
    // public function parent(): BelongsTo
    // {
    //     return $this->belongsTo(static::class, 'parent_department_code', 'code');
    // }

    // public function children(): HasMany
    // {
    //     return $this->hasMany(static::class, 'parent_department_code', 'code');
    // }

    /** Divisions: division.dept_code → department.code */
    public function divisions(): HasMany
    {
        return $this->hasMany(Division::class, 'dept_code', 'code');
    }

    /** DesigDeptTree: desig_dept_tree.dept_code → department.code */
    public function designationTree(): HasMany
    {
        return $this->hasMany(DesigDeptTree::class, 'dept_code', 'code');
    }

    /**
     * Employees via pivot.
     * Pivot table: xlr8_admin_emp_department_pivot
     * Pivot FK cols: dept_code (string), employee_code (string)
     */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(
            Employee::class,
            'xlr8_admin_emp_department_pivot',
            'dept_code',
            'employee_code',
            'code',
            'code'
        )->withPivot('division_code', 'assignment_type', 'is_current', 'from_date', 'to_date')
            ->withTimestamps();
    }

    // ── Scopes ────────────────────────────────────────────────────────────────
    // public function scopeActive($q)
    // {
    //     return $q->where('is_active', true);
    // }
    /** Departments without a parent department. */
    public function scopeTopLevel($q)
    {
        return $q->whereNull('parent_department_code');
    }

    /** Store the code trimmed and upper-case. */
    public function setCodeAttribute(string $v): void
    {
        $this->attributes['code'] = strtoupper(trim($v));
    }
}
