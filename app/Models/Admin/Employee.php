<?php

namespace App\Models\Admin;

use App\Models\BaseModel;
use App\Services\Org\EmployeeService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * An employee (code BMPL-####, linked to its person by `person_code`): designation and primary org placement. Written through EmployeeService (DEC-054); audited (DEC-108).
 */
class Employee extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log
    use CrudTrait, HasFactory;

    protected $table = 'xlr8_admin_employee';

    /** Field rules and transformations live in the entity service (DEC-050/054). */
    protected string $entityService = EmployeeService::class;

    protected $fillable = [
        'code',
        'person_code',
        'desig_code',
        'designation_code',
        'primary_branch_code',
        'primary_loc_code',
        'primary_dept_code',
        'primary_div_code',
        'vertical_code',
        'segment_code',
        'sub_segment_code',
        'reporting_manager_code',
        'reporting_emp_code',
        'oem_id',
        'mile_id',
        'employment_type',
        'employment_status',
        'joining_date',
        'confirmation_date',
        'separation_date',
        'separation_reason',
        'blood_group',
        'nationality',
        'father_name',
        'mother_name',
        'passport_no',
        'no_of_children',
        'marriage_date',
        'biometric_id',
        'pf_eligible',
        'pf_reg_type',
        'pf_number',
        'uan_number',
        'pf_joining_date',
        'eps_membership',
        'abry_eligible',
        'esi_eligible',
        'esi_number',
        'pt_establishment_id',
        'lwf_eligible',
        'salary_payment_mode',
        'salary_structure_type',
        'shift_type',
        'shift_name',
        'late_arrival_window',
        'early_going_window',
        'leave_rule',
        'week_off',
        'wo_work_compensation',
        'comp_off_applicable',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'pf_eligible' => 'boolean',
        'esi_eligible' => 'boolean',
        'lwf_eligible' => 'boolean',
        'joining_date' => 'date',
        'confirmation_date' => 'date',
        'separation_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    // RELATIONSHIPS

    /** The employee's person (by `person_code`). */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_code', 'person_code');
    }

    /** The person's display name. */
    public function getDisplayNameAttribute(): ?string
    {
        return $this->person?->display_name;
    }

    /**
     * New clean relation to Designation (which now acts as Spatie Role)
     */
    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'designation_code', 'code');
    }

    /**
     * Legacy relation (still works)
     */
    public function designationLegacy(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'desig_code', 'code');
    }

    // ── Pivot Relations (Organization Structure) ─────────────────

    /**
     * Dead relation: the employee–division pivot table does not exist (BUG-158); use `primary_div_code` and the user's scopes.
     */
    public function divisions(): BelongsToMany
    {
        return $this->belongsToMany(Division::class, 'xlr8_admin_emp_division_pivot', 'employee_code', 'div_code')
            ->withPivot(['from_date', 'to_date'])
            ->wherePivotNull('to_date')
            ->whereNull('xlr8_admin_emp_division_pivot.deleted_at');
    }

    // ACCESSORS / HELPERS

    /** The designation code (new `designation_code`, else legacy `desig_code`). */
    public function getDesignationCodeAttribute(): ?string
    {
        return $this->attributes['designation_code'] ?? $this->attributes['desig_code'] ?? null;
    }

    /** The designation's name (new or legacy relation), or null. */
    public function getDesignationNameAttribute(): ?string
    {
        return $this->designation?->name ?? $this->designationLegacy?->name ?? null;
    }

    /** The primary branch code column, or null. */
    public function getPrimaryBranchCodeAttribute(): ?string
    {
        return $this->attributes['primary_branch_code'] ?? null;
    }

    /** The primary location code (`primary_loc_code`), or null. */
    public function getPrimaryLocationCodeAttribute(): ?string
    {
        return $this->attributes['primary_loc_code'] ?? null;
    }

    /** The primary department code (`primary_dept_code`), or null. */
    public function getPrimaryDepartmentCodeAttribute(): ?string
    {
        return $this->attributes['primary_dept_code'] ?? null;
    }

    /** The primary division code (`primary_div_code`), or null. */
    public function getPrimaryDivisionCodeAttribute(): ?string
    {
        return $this->attributes['primary_div_code'] ?? null;
    }

    // SCOPES

    // public function scopeActive($query)
    // {
    //     return $query->where('is_active', true);
    // }

    // BOOT (Auto-sync desig_code ↔ designation_code during transition)

    protected static function boot()
    {
        parent::boot();

        static::saving(function (self $employee) {
            // Keep legacy and new column in sync during transition period
            if (empty($employee->designation_code) && ! empty($employee->desig_code)) {
                $employee->designation_code = strtoupper(trim($employee->desig_code));
            }

            if (empty($employee->desig_code) && ! empty($employee->designation_code)) {
                $employee->desig_code = strtoupper(trim($employee->designation_code));
            }

            // Always store codes in UPPERCASE
            if ($employee->designation_code) {
                $employee->designation_code = strtoupper(trim($employee->designation_code));
            }
            if ($employee->desig_code) {
                $employee->desig_code = strtoupper(trim($employee->desig_code));
            }
        });
    }
}
