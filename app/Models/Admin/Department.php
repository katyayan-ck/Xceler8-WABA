<?php

namespace App\Models\Admin;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Services\Org\DepartmentService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Table: xlr8_admin_department
 * POST-MIGRATION: dept_code dropped. Only `code` is authoritative.
 * cross-table refs: employee.primary_dept_code, division.dept_code → department.code
 *
 * @property mixed $code
 * @property mixed $is_active
 * @property mixed $name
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

    // ── Relations ─────────────────────────────────────────────────────────────

    /** Divisions: division.dept_code → department.code */
    public function divisions(): HasMany
    {
        return $this->hasMany(Division::class, 'dept_code', 'code');
    }

    /** DesigDeptTree: desig_dept_tree.dept_code → department.code — optional feature, off (setting `org.designation_tree`, DEC-200); unused while off */
    public function designationTree(): HasMany
    {
        return $this->hasMany(DesigDeptTree::class, 'dept_code', 'code');
    }

    // ── Scopes ────────────────────────────────────────────────────────────────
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
