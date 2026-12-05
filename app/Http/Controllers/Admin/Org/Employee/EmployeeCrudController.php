<?php

namespace App\Http\Controllers\Admin\Org\Employee;

use App\Models\Admin\Branch;
use App\Models\Admin\Department;
use App\Models\Admin\Designation;
use App\Models\Admin\Division;
use App\Models\Admin\Employee;
use App\Models\Admin\Location;
use App\Models\Admin\Person;
use App\Models\Admin\UserType;
use App\Models\Admin\Vertical;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Services\HR\EmployeeJourneyService;
use App\Services\IAM\AccessMap;
use App\Services\Org\EmployeeService;
use App\Services\OrgService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Users Info → Employee (DEC-213): the employee list plus create / edit / delete over `EmployeeService` (DEC-054). The
 * form is drawn from `EmployeeService::formSchema()` (the one field definition, DEC-050); a change of the org fields
 * records the employee journey (`EmployeeJourneyService`). Checks are `org.empl.*`; OR doors (`config/access_or.php`)
 * also let the `org.user.*` holders in for now.
 */
class EmployeeCrudController extends CrudController
{
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }

    /** The employee list data for the grid (Backpack search) (needs `org.empl.vw`). */
    public function search()
    {
        if (! backpack_user()->can('org.empl.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view employees.');
        }

        return $this->traitSearch();
    }

    /** The expandable detail row of one employee in the list (needs `org.empl.vw`). */
    public function showDetailsRow($id)
    {
        if (! backpack_user()->can('org.empl.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view employees.');
        }

        return $this->traitShowDetailsRow($id);
    }

    /** Form sections: field names in order (fields not listed land in "Other"; `HIDDEN` are never shown). */
    public const SECTIONS = [
        'Job' => ['code', 'person_code', 'designation_code', 'primary_branch_code', 'primary_loc_code', 'primary_dept_code',
            'primary_div_code', 'vertical_code', 'segment_code', 'sub_segment_code', 'reporting_manager_code', 'reporting_emp_code',
            'employment_type', 'employment_status', 'joining_date', 'confirmation_date', 'separation_date', 'separation_reason',
            'oem_id', 'mile_id'],
        'Personal' => ['blood_group', 'nationality', 'father_name', 'mother_name', 'passport_no', 'no_of_children',
            'marriage_date', 'biometric_id'],
        'Statutory and payroll' => ['pf_eligible', 'pf_reg_type', 'pf_number', 'uan_number', 'pf_joining_date', 'eps_membership',
            'abry_eligible', 'esi_eligible', 'esi_number', 'pt_establishment_id', 'lwf_eligible', 'salary_payment_mode',
            'salary_structure_type'],
        'Shift and leave' => ['shift_type', 'shift_name', 'late_arrival_window', 'early_going_window', 'leave_rule', 'week_off',
            'wo_work_compensation', 'comp_off_applicable'],
    ];

    /** Derived columns the form never shows (`desig_code` mirrors `designation_code`). */
    public const HIDDEN = ['desig_code'];

    /** The org placement whose change is recorded in the employee journey. */
    public const JOURNEY_FIELDS = ['designation_code', 'primary_branch_code', 'primary_loc_code', 'primary_dept_code',
        'primary_div_code', 'vertical_code', 'segment_code', 'sub_segment_code', 'reporting_manager_code'];

    /** Backpack set-up of the employee screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Employee::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/org/employee');
        CRUD::setEntityNameStrings('employee', 'employees');
    }

    protected function setupListOperation()
    {
        if (! backpack_user()->can('org.empl.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view employees.');
        }

        $this->crud->setListView('admin.org.employee.list');
    }

    /** The employee list screen (needs `org.empl.vw`). */
    public function index()
    {
        if (! backpack_user()->can('org.empl.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view employees.');
        }

        $this->crud->setListView('admin.org.employee.list');

        $employees = Employee::with(['person', 'designation'])
            ->select([
                'id',
                'code',
                'person_code',
                'designation_code',
                'primary_branch_code',
                'primary_dept_code',
                'joining_date',
                'employment_type',
                'employment_status',
            ])
            ->orderBy('id', 'desc')
            ->get();

        $map = app(AccessMap::class);
        $canEdit = $map->allows('org.employee.edit', backpack_user());
        $canDelete = $map->allows('org.employee.destroy', backpack_user());
        $gridData = $employees->map(function ($emp, $index) use ($canEdit, $canDelete) {
            $mapped = $emp->toArray();
            $mapped['serial_no'] = $index + 1;
            $mapped['joining_date'] = site_date($emp->joining_date);
            $mapped['person_name'] = $emp->person
                ? trim($emp->person->first_name.' '.$emp->person->last_name)
                : '—';
            $mapped['designation_name'] = $emp->designation->name ?? '—';
            $mapped['branch_name'] = $emp->primary_branch_code ? OrgService::branchName($emp->primary_branch_code) : '—';
            $mapped['department_name'] = $emp->primary_dept_code ? OrgService::departmentName($emp->primary_dept_code) : '—';
            $mapped['is_active'] = $emp->employment_status === 'active';

            // DEC-213: edit / delete here; the person's own details stay on the Person screen
            $actions = [];
            if ($canEdit) {
                $actions[] = RowAction::link('edit', route('org.employee.edit', $emp->id));
            }
            if ($emp->person) {
                $actions[] = RowAction::link('open', backpack_url("org/person/{$emp->person->id}/edit"), [], __('ui.tips.open_person'));   // DEC-118
            }
            if ($canDelete) {
                $actions[] = RowAction::button('delete', ['class' => 'js-employee-delete', 'data-url' => route('org.employee.destroy', $emp->id), 'data-code' => $emp->code]);
            }
            $mapped['action'] = $actions ? RowAction::group(...$actions) : '';

            return $mapped;
        })->values();

        return view('admin.org.employee.list', [
            'title' => 'All Employees',
            'canCreate' => app(AccessMap::class)->allows('org.employee.create', backpack_user()),
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no',         'headerName' => 'S.No.'],
                    ['field' => 'code',              'headerName' => 'Employee Code'],
                    ['field' => 'person_name',       'headerName' => 'Employee Name'],
                    ['field' => 'designation_name',  'headerName' => 'Designation'],
                    ['field' => 'branch_name',       'headerName' => 'Branch'],
                    ['field' => 'department_name',   'headerName' => 'Department'],
                    ['field' => 'joining_date',      'headerName' => 'Joining Date'],
                    ['field' => 'is_active',         'headerName' => 'Active'],
                    ['field' => 'action',            'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The new-employee form (needs `org.empl.cr`). */
    public function create(EmployeeService $employees): View
    {
        if (! backpack_user()->can('org.empl.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create employees.');
        }

        return view('admin.org.employee.form', $this->formData($employees, null) + ['nextCode' => $employees->nextCode()]);
    }

    /** Save a new employee for an existing person (needs `org.empl.cr`); the journey starts on the joining date. */
    public function store(Request $request, EmployeeService $employees, EmployeeJourneyService $journey): RedirectResponse
    {
        if (! backpack_user()->can('org.empl.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create employees.');
        }
        $input = $this->input($request, $employees, null);
        $employee = DB::transaction(function () use ($employees, $journey, $input) {
            $employee = $employees->create($input);
            $journey->recordChange($employee, $this->placement($employee), 'other', $employee->joining_date ?? now(),
                'Created on the Employee screen', actorId: backpack_user()->id);

            return $employee;
        });

        return redirect()->route('org.employee.edit', $employee->id)->with('success', __('org.flash.employee_created', ['code' => $employee->code]));
    }

    /** The edit form of one employee (needs `org.empl.ed`). */
    public function edit(EmployeeService $employees, int $id): View
    {
        if (! backpack_user()->can('org.empl.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit employees.');
        }

        return view('admin.org.employee.form', $this->formData($employees, Employee::query()->with('person')->findOrFail($id)));
    }

    /** Save an employee (needs `org.empl.ed`); a change of placement is recorded in the journey with its reason and date. */
    public function update(Request $request, EmployeeService $employees, EmployeeJourneyService $journey, int $id): RedirectResponse
    {
        if (! backpack_user()->can('org.empl.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit employees.');
        }
        $employee = Employee::query()->findOrFail($id);
        $meta = $request->validate([
            'change_reason' => ['nullable', Rule::in(EmployeeJourneyService::CHANGE_REASONS)],
            'effective_date' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ], [], ['change_reason' => __('org.fields.change_reason'), 'effective_date' => __('org.fields.effective_date')]);
        $input = $this->input($request, $employees, $employee);
        $before = $this->placement($employee);
        DB::transaction(function () use ($employees, $journey, $employee, $input, $before, $meta) {
            $saved = $employees->update($employee, $input);
            if ($this->placement($saved) !== $before) {
                $journey->recordChange($saved, $this->placement($saved), $meta['change_reason'] ?? 'other',
                    $meta['effective_date'] ?? now(), $meta['remarks'] ?? null, actorId: backpack_user()->id);
            }
        });

        return redirect()->route('org.employee.edit', $employee->id)->with('success', __('org.flash.employee_saved', ['code' => $employee->code]));
    }

    /** Persons without an employee record, for the new-employee form's picker (Select2 JSON; needs `org.empl.cr`). */
    public function persons(Request $request): JsonResponse
    {
        if (! backpack_user()->can('org.empl.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create employees.');
        }
        $term = trim((string) $request->query('q', ''));
        $rows = Person::query()
            ->whereNotIn('person_code', Employee::withTrashed()->select('person_code')->whereNotNull('person_code'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('person_code', 'like', "%{$term}%")
                ->orWhere('first_name', 'like', "%{$term}%")->orWhere('last_name', 'like', "%{$term}%")))
            ->orderBy('first_name')->limit(30)->get(['person_code', 'first_name', 'last_name']);

        return response()->json(['results' => $rows->map(fn (Person $p) => [
            'id' => $p->person_code, 'text' => trim($p->first_name.' '.$p->last_name).' ('.$p->person_code.')',
        ])->values()]);
    }

    /** Delete one employee through the service (needs `org.empl.dl`; refused while a login is linked). */
    public function destroy(Request $request, EmployeeService $employees, int $id): JsonResponse|RedirectResponse
    {
        if (! backpack_user()->can('org.empl.dl')) {
            abort(403, 'Unauthorized. You do not have permission to delete employees.');
        }
        $employee = Employee::query()->findOrFail($id);
        $employees->delete($employee);
        $message = __('org.flash.employee_deleted', ['code' => $employee->code]);

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'message' => $message])
            : redirect()->route('org.employee.index')->with('success', $message);
    }

    /**
     * The form's data: sections of the schema and the options of every reference / choice field.
     *
     * @return array<string, mixed>
     */
    private function formData(EmployeeService $employees, ?Employee $employee): array
    {
        $schema = array_diff_key($employees->formSchema(), array_flip(self::HIDDEN));
        $sections = [];
        $placed = [];
        foreach (self::SECTIONS as $title => $names) {
            foreach ($names as $name) {
                if (isset($schema[$name])) {
                    $sections[$title][$name] = $schema[$name];
                    $placed[$name] = true;
                }
            }
        }
        foreach (array_diff_key($schema, $placed) as $name => $field) {
            $sections['Other'][$name] = $field;
        }
        $typeCodes = UserType::query()->where('is_active', true)->pluck('code')->map(fn ($c) => strtoupper((string) $c))->reject(fn ($c) => $c === 'EMP')->all();
        $pairs = fn ($rows) => $rows->mapWithKeys(fn ($r) => [(string) $r->code => $r->code.' : '.$r->name])->all();
        $managers = OrgService::managerOptions();

        return [
            'title' => $employee ? 'Edit Employee '.$employee->code : 'New Employee',
            'employee' => $employee,
            'sections' => $sections,
            'options' => [
                'designation_code' => $pairs(Designation::query()->where('is_active', true)->whereNotIn('code', $typeCodes)->orderBy('name')->get(['code', 'name'])),
                'primary_branch_code' => $pairs(Branch::query()->where('is_active', true)->orderBy('name')->get(['code', 'name'])),
                'primary_loc_code' => $pairs(Location::query()->where('is_active', true)->orderBy('name')->get(['code', 'name'])),
                'primary_dept_code' => $pairs(Department::query()->where('is_active', true)->orderBy('name')->get(['code', 'name'])),
                'primary_div_code' => $pairs(Division::query()->where('is_active', true)->orderBy('name')->get(['code', 'name'])),
                'vertical_code' => $pairs(Vertical::query()->where('is_active', true)->orderBy('name')->get(['code', 'name'])),
                'segment_code' => $pairs(Segment::query()->where('is_active', true)->orderBy('name')->get(['code', 'name'])),
                'sub_segment_code' => $pairs(SubSegment::query()->where('is_active', true)->orderBy('name')->get(['code', 'name'])),
                'reporting_manager_code' => $managers,
                'reporting_emp_code' => $managers,
            ],
            'changeReasons' => EmployeeJourneyService::CHANGE_REASONS,
            'journeyFields' => self::JOURNEY_FIELDS,
        ];
    }

    /**
     * The service input from the form: every shown field (flags as booleans); on edit the immutable ones are left out.
     *
     * @return array<string, mixed>
     */
    private function input(Request $request, EmployeeService $employees, ?Employee $employee): array
    {
        $input = [];
        // a blank value for a NOT NULL column (DB default, e.g. salary_payment_mode) is left out: the stored value or the default stays
        $notNull = collect(Schema::getColumns((new Employee)->getTable()))->where('nullable', false)->pluck('name')->all();
        foreach (array_diff_key($employees->formSchema(), array_flip(self::HIDDEN)) as $name => $field) {
            if ($employee !== null && $field['immutable']) {
                continue;
            }
            $value = $field['kind'] === 'flag' ? $request->boolean($name) : $request->input($name);
            if (($value === null || $value === '') && in_array($name, $notNull, true)) {
                continue;
            }
            $input[$name] = $value;
        }
        if ($employee === null && trim((string) ($input['code'] ?? '')) === '') {
            unset($input['code']);   // generated by the service
        }

        return $input;
    }

    /** @return array<string, mixed> the org placement recorded in the journey */
    private function placement(Employee $employee): array
    {
        return array_intersect_key($employee->only(self::JOURNEY_FIELDS), array_flip(self::JOURNEY_FIELDS));
    }
}
