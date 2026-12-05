<?php

declare(strict_types=1);

namespace App\Services\Org;

use App\Models\Admin\Division;
use App\Models\Admin\Employee;
use App\Models\Admin\Location;
use App\Models\User;
use App\Rules\EmployeeCode;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use Illuminate\Database\Eloquent\Model;

/**
 * Employees (xlr8_admin_employee) — their only write path (DEC-050/054). Used by the User
 * onboarding screen, the user importer and HR designation changes.
 *
 * - `code` is BMPL-####, generated (next number) when not given; immutable.
 * - `person_code` is fixed at create; org placement columns are codes that must exist (live rows).
 * - `desig_code` (legacy) always mirrors `designation_code`.
 *
 * @extends EntityService<Employee>
 */
final class EmployeeService extends EntityService
{
    public const EMPLOYMENT_TYPES = ['permanent', 'probation', 'apprentice', 'contract', 'temporary'];

    public const EMPLOYMENT_STATUSES = ['active', 'inactive', 'separated', 'terminated', 'absconded'];

    protected function model(): string
    {
        return Employee::class;
    }

    /**
     * Field definitions of an employee (DEC-050): code (generated when blank), person, designation, org placement, manager, dates.
     */
    public function fields(): array
    {
        return [
            Field::code('code', 20)->label('Emp Code')->format('BMPL-#### (generated when blank)')
                ->rules(new EmployeeCode)->unique(includeTrashed: true)->immutable(),
            Field::reference('person_code', 'xlr8_admin_person', 20, 'person_code')->label(__('org.fields.person_code'))->required()->immutable(),
            Field::reference('designation_code', 'xlr8_admin_designation', 20)->label(__('org.fields.designation_code')),
            Field::code('desig_code', 20)->format('Legacy mirror of designation_code'),
            Field::reference('primary_branch_code', 'xlr8_admin_branch', 10)->synonyms('Branch')->label(__('org.fields.primary_branch_code')),
            Field::reference('primary_loc_code', 'xlr8_admin_location', 10)->synonyms('Location')->label(__('org.fields.primary_loc_code')),
            Field::reference('primary_dept_code', 'xlr8_admin_department', 10)->label(__('org.fields.primary_dept_code')),
            Field::reference('primary_div_code', 'xlr8_admin_division', 10)->synonyms('Division')->label(__('org.fields.primary_div_code')),
            Field::reference('vertical_code', 'xlr8_admin_vertical', 10)->label(__('org.fields.vertical_code')),
            Field::reference('segment_code', 'xlr8_vehicle_segment', 10)->synonyms('Segment')->label(__('org.fields.primary_segment_code')),
            Field::reference('sub_segment_code', 'xlr8_vehicle_subsegment', 10)->synonyms('SubSegment')->label(__('org.fields.primary_sub_segment_code')),
            Field::code('reporting_manager_code', 20)->label('Reporting Manager'),
            Field::code('reporting_emp_code', 20)->label('Reporting Employee'),
            Field::text('oem_id', 50)->label('OEM ID'),
            Field::text('mile_id', 30)->label('OEM Mile ID'),
            // DEC-289 (owner 22-11): the UserData workbook's new columns, captured as given — their rules come later
            Field::text('mile_training_status', 50)->label('Mile training status'),
            Field::date('mile_training_expiry')->label('Mile training expiry date'),
            Field::text('actual_skill_status', 50)->label('Actual skill status'),
            Field::text('expense_rule_approval', 150)->label('Expense Rule Approval'),
            Field::text('expense_authenticator', 150)->label('Expense Authenticator'),
            Field::text('cug_sim_number', 20)->label('CUG Sim Number'),
            Field::text('hrms_employee_type', 50)->label('Employee Type (HRMS)'),
            Field::text('hrms_employee_status', 50)->label('Employee Status (HRMS)'),
            Field::text('sub_department', 100)->label('Sub Department'),
            Field::text('office_location', 150)->label('Office Location'),
            Field::choice('employment_type', self::EMPLOYMENT_TYPES)->label(__('org.fields.employment_type'))->required()->default('permanent'),
            Field::choice('employment_status', self::EMPLOYMENT_STATUSES)->label('Employee Status')->required()->default('active'),
            Field::date('joining_date')->label(__('org.fields.date_of_joining')),
            Field::date('confirmation_date'),
            Field::date('separation_date')->rules('after_or_equal:joining_date'),
            Field::text('separation_reason', 150),
            Field::make('blood_group')->format('A+, A-, B+, B-, AB+, AB-, O+, O- ("B Positive" / "O -ve" read as B+ / O-)')->transform('trim', 'blood_group')
                ->rules('in:A+,A-,B+,B-,AB+,AB-,O+,O-'),
            Field::name('nationality', 50),
            Field::name('father_name', 100)->label('Father Name'),
            Field::name('mother_name', 100),
            Field::make('passport_no')->format('Letters/digits, upper-case')->transform('trim', 'uppercase')->rules('alpha_num', 'max:20'),
            Field::integer('no_of_children')->rules('max:20'),
            Field::date('marriage_date'),
            Field::text('biometric_id', 20),
            Field::flag('pf_eligible', false),
            Field::choice('pf_reg_type', ['new', 'existing']),
            Field::make('pf_number')->transform('trim', 'uppercase')->rules('string', 'max:30'),
            Field::make('uan_number')->label('UAN')->format('12 digits')->transform('trim')->rules('digits:12')->unique(includeTrashed: true),
            Field::date('pf_joining_date'),
            Field::flag('eps_membership', false),
            Field::flag('abry_eligible', false),
            Field::flag('esi_eligible', false),
            Field::make('esi_number')->label('ESI Number')->format('Digits, max 20')->transform('trim')->rules('regex:/^\d{10,20}$/')->unique(includeTrashed: true),
            Field::text('pt_establishment_id', 30),
            Field::flag('lwf_eligible', false),
            Field::choice('salary_payment_mode', ['bank', 'cash', 'cheque']),
            Field::choice('salary_structure_type', ['statutory_limit', 'above_statutory_limit']),
            Field::choice('shift_type', ['flexible', 'fixed']),
            Field::text('shift_name', 50),
            Field::integer('late_arrival_window')->rules('max:1440'),
            Field::integer('early_going_window')->rules('max:1440'),
            Field::text('leave_rule', 50),
            Field::text('week_off', 30),
            Field::flag('wo_work_compensation', false),
            Field::flag('comp_off_applicable', false),
        ];
    }

    /** Next free BMPL-#### code. */
    public function nextCode(): string
    {
        $max = Employee::withTrashed()->where('code', 'like', 'BMPL-%')
            ->selectRaw("MAX(CAST(SUBSTRING_INDEX(code, '-', -1) AS UNSIGNED)) as max_num")
            ->value('max_num') ?? 0;

        return 'BMPL-'.str_pad((string) ((int) $max + 1), 4, '0', STR_PAD_LEFT);
    }

    protected function derive(array $data, array $input): array
    {
        if (array_key_exists('designation_code', $data)) {
            $data['desig_code'] = $data['designation_code'];
        }

        return $data;
    }

    /** @var array<string, string> DEC-089: fields every employee must carry */
    private const REQUIRED_PRIMARIES = [
        'primary_branch_code' => 'Primary branch', 'primary_loc_code' => 'Primary location',
        'primary_dept_code' => 'Primary department', 'primary_div_code' => 'Primary division', 'vertical_code' => 'Vertical',
    ];

    protected function beforeCreate(array &$data): void
    {
        $data['code'] ??= $this->nextCode();
        $this->checkPrimaries($data, null);
        $this->checkManager($data, null);
    }

    /** DEC-213: an employee with a login cannot be deleted (delete or re-link the user first). */
    protected function beforeDelete(Model $model): void
    {
        if (User::query()->where('emp_code', $model->getAttribute('code'))->exists()) {
            $this->fail('code', 'This employee has a login — delete or re-link the user first.');
        }
    }

    protected function beforeUpdate(Model $model, array &$data): void
    {
        $this->checkPrimaries($data, $model);
        $this->checkManager($data, $model);
    }

    /**
     * "Reporting to" (owner 05-10): when it changes, the manager must be an existing employee, not the employee
     * themselves, and not someone below them in the reporting chain (that would make a loop up / down the tree).
     *
     * @param  array<string, mixed>  $data
     */
    private function checkManager(array &$data, ?Model $model): void
    {
        if (! array_key_exists('reporting_manager_code', $data)) {
            return;
        }
        $manager = strtoupper(trim((string) $data['reporting_manager_code']));
        $data['reporting_manager_code'] = $manager === '' ? null : $manager;
        if ($manager === '' || $manager === strtoupper((string) $model?->getAttribute('reporting_manager_code'))) {
            return;
        }
        $self = strtoupper((string) ($model?->getAttribute('code') ?? $data['code'] ?? ''));
        if ($manager === $self) {
            $this->fail('reporting_manager_code', 'An employee cannot report to themselves.');
        }
        if (! Employee::query()->where('code', $manager)->exists()) {
            $this->fail('reporting_manager_code', "Reporting manager {$manager} is not an employee.");
        }
        // walk up from the new manager: meeting this employee means the manager reports (indirectly) to them
        $seen = [];
        for ($code = $manager; $code !== '' && $self !== '' && count($seen) < 50;) {
            if ($code === $self) {
                $this->fail('reporting_manager_code', "{$manager} already reports to this employee — that would make a reporting loop.");
            }
            $seen[$code] = true;
            $code = strtoupper((string) Employee::query()->where('code', $code)->value('reporting_manager_code'));
            if (isset($seen[$code])) {
                break;
            }
        }
    }

    /**
     * DEC-089 (owner rule 30-09): the primary location belongs to the primary branch and the primary division to the
     * primary department (the four primaries and the vertical are required fields). Checked when either side changes.
     */
    /** @param  array<string, mixed>  $data */
    private function checkPrimaries(array &$data, ?Model $model): void
    {
        // a blank primary location / division defaults to the parent's same-code child (every parent has one, DEC-089)
        // — on create, or when the parent itself changes; never on a re-save of an unchanged legacy row (DEC-050: no silent
        // correction of stored data)
        foreach (['primary_loc_code' => 'primary_branch_code', 'primary_div_code' => 'primary_dept_code'] as $child => $parent) {
            $parentChanges = $model === null || (array_key_exists($parent, $data) && (string) $data[$parent] !== (string) $model->getAttribute($parent));
            if ($parentChanges && ! empty($data[$parent]) && empty($data[$child]) && empty($model?->getAttribute($child))) {
                $data[$child] = $data[$parent];
            }
        }
        $value = fn (string $key) => array_key_exists($key, $data) ? $data[$key] : $model?->getAttribute($key);
        // DEC-054: only what this save changes is checked (legacy rows that already break the rule stay editable)
        $changed = fn (string $key) => $model === null ? true : (array_key_exists($key, $data) && (string) $data[$key] !== (string) $model->getAttribute($key));
        // required on create; on update only when the edit would clear a value that is set (legacy rows that never had
        // one stay editable until they get one)
        foreach (self::REQUIRED_PRIMARIES as $key => $label) {
            $clearing = $model !== null && array_key_exists($key, $data) && ! empty($model->getAttribute($key));
            if (($model === null || $clearing) && empty($value($key))) {
                $this->fail($key, "{$label} is required (DEC-089: every employee has a primary branch, location, department, division and a vertical).");
            }
        }
        if ($changed('primary_branch_code') || $changed('primary_loc_code')) {
            [$branch, $location] = [$value('primary_branch_code'), $value('primary_loc_code')];
            if ($branch && $location && Location::query()->where('code', $location)->value('branch_code') !== $branch) {
                $this->fail('primary_loc_code', "Primary location {$location} does not belong to primary branch {$branch}.");
            }
        }
        if ($changed('primary_dept_code') || $changed('primary_div_code')) {
            [$department, $division] = [$value('primary_dept_code'), $value('primary_div_code')];
            if ($department && $division && Division::query()->where('code', $division)->value('dept_code') !== $department) {
                $this->fail('primary_div_code', "Primary division {$division} does not belong to primary department {$department}.");
            }
        }
    }
}
