<?php

namespace Tests\Feature\Admin\Org;

use App\Models\Admin\Branch;
use App\Models\Admin\Department;
use App\Models\Admin\Designation;
use App\Models\Admin\Employee;
use App\Models\Admin\EmployeeHistory;
use App\Models\Admin\Vertical;
use App\Models\User;
use App\Services\Person\PersonRecordService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-213: Users Info → Employee — create / edit / delete over EmployeeService, open to the User permissions (OR doors)
 * as well as the employee ones; a placement change is recorded in the journey; an employee with a login is not deleted.
 */
class EmployeeScreenTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    private function as(string ...$permissions): static
    {
        $user = User::create(['username' => 'emp_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $user->givePermissionTo($permissions);
        $this->flushSession();
        $this->app['auth']->guard('backpack')->setUser($user->fresh());

        return $this;
    }

    /** @return array<string, string> valid primaries from the test copy (DEC-089) */
    private function primaries(): array
    {
        return [
            'primary_branch_code' => (string) (Branch::query()->toBase()->value('code') ?? $this->markTestSkipped('no branch')),
            'primary_dept_code' => (string) (Department::query()->toBase()->value('code') ?? $this->markTestSkipped('no department')),
            'vertical_code' => (string) (Vertical::query()->toBase()->value('code') ?? $this->markTestSkipped('no vertical')),
            'employment_type' => 'permanent',
            'employment_status' => 'active',
        ];
    }

    /** @return array<string, mixed> what the edit form posts: every current value (dates as Y-m-d) */
    private function formOf(Employee $employee): array
    {
        return collect($employee->fresh()->getAttributes())
            ->except(['id', 'code', 'person_code', 'desig_code', 'created_at', 'updated_at', 'deleted_at', 'created_by', 'updated_by', 'deleted_by'])
            ->map(fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2} /', $v) ? substr($v, 0, 10) : $v)
            ->all();
    }

    public function test_the_user_permissions_open_the_screens_and_each_action_needs_its_own(): void
    {
        $this->as('sls.bkng.vw')->get(route('org.employee.index'))->assertForbidden();
        $this->as('org.user.vw')->get(route('org.employee.index'))->assertOk()->assertDontSee(route('org.employee.create'));
        $this->get(route('org.employee.create'))->assertForbidden();
        $this->as('org.empl.vw')->get(route('org.employee.index'))->assertOk();

        $this->as('org.user.vw', 'org.user.cr')->get(route('org.employee.create'))->assertOk()->assertSee('Statutory and payroll');
        $person = app(PersonRecordService::class)->create(['display_name' => 'Zz Picker Person']);
        $this->getJson(route('org.employee.persons', ['q' => $person->person_code]))->assertOk()->assertJsonPath('results.0.id', $person->person_code);

        $employee = Employee::query()->firstOrFail();
        $this->as('org.user.vw', 'org.user.ed')->get(route('org.employee.edit', $employee->id))->assertOk()->assertSee($employee->code);
    }

    public function test_create_edit_and_delete_go_through_the_service_and_the_journey(): void
    {
        $person = app(PersonRecordService::class)->create(['display_name' => 'Zz Employee Screen']);
        $this->as('org.user.vw', 'org.user.cr', 'org.user.ed', 'org.user.dl');

        $this->post(route('org.employee.store'), ['person_code' => $person->person_code, 'pf_eligible' => '1'] + $this->primaries())
            ->assertRedirect()->assertSessionHasNoErrors();
        $employee = Employee::query()->where('person_code', $person->person_code)->firstOrFail();
        $this->assertStringStartsWith('BMPL-', $employee->code);
        $this->assertTrue((bool) $employee->pf_eligible);
        $this->assertSame(1, EmployeeHistory::query()->where('emp_code', $employee->code)->count(), 'the journey starts');

        // a placement change is recorded with its reason; other fields are not
        $designation = Designation::query()->where('is_active', true)->value('code') ?? $this->markTestSkipped('no designation');
        $this->put(route('org.employee.update', $employee->id), ['designation_code' => $designation, 'change_reason' => 'promotion',
            'effective_date' => now()->format('Y-m-d'), 'nationality' => 'Indian'] + $this->formOf($employee))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($designation, $employee->fresh()->designation_code);
        $this->assertTrue(EmployeeHistory::query()->where('emp_code', $employee->code)->where('change_reason', 'promotion')->exists());
        $this->put(route('org.employee.update', $employee->id), ['father_name' => 'Zz Father'] + $this->formOf($employee))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, EmployeeHistory::query()->where('emp_code', $employee->code)->count(), 'no placement change, no journey row');

        // a bad value comes back as a field error
        $this->put(route('org.employee.update', $employee->id), ['employment_type' => 'nonsense'] + $this->formOf($employee))
            ->assertSessionHasErrors('employment_type');

        $this->deleteJson(route('org.employee.destroy', $employee->id))->assertOk();
        $this->assertSoftDeleted($employee);
    }

    public function test_an_employee_with_a_login_is_not_deleted(): void
    {
        $user = User::query()->whereNotNull('emp_code')->whereHas('employee')->first() ?? $this->markTestSkipped('no user with an employee');
        $employee = Employee::query()->where('code', $user->emp_code)->firstOrFail();

        $this->as('org.empl.vw', 'org.empl.dl')->deleteJson(route('org.employee.destroy', $employee->id))->assertStatus(422)->assertJsonValidationErrors('code');
        $this->assertNotSoftDeleted($employee);
    }
}
