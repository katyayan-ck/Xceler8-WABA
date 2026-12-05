<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-311 (owner 25-11): the designation / role CXH "Customer Experience Head" with the union of the CXM and CRM
 * permissions; Tejesvi (BMPL-0774, Service) and Deepmala (BMPL-0772, Sales) move into it — the employee's designation, the
 * login's role and a `designation_change` journey row. Guarded (a missing table / employee is skipped). What it changed is
 * noted in `storage/app/private/migration-backups/dec288-{database}.json`, so down() puts back exactly that.
 */
return new class extends Migration
{
    private const CODE = 'CXH';

    private const NAME = 'Customer Experience Head';

    /** @var list<string> the designations whose permissions CXH gets (union) */
    private const COPY_FROM = ['CXM', 'CRM'];

    /** @var list<string> the employees who move into CXH */
    private const EMPLOYEES = ['BMPL-0774', 'BMPL-0772'];

    public function up(): void
    {
        foreach (['xlr8_admin_designation', 'xlr8_iam_role_has_permissions', 'xlr8_iam_model_has_roles', 'xlr8_admin_employee', 'users'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }
        $note = ['created' => false, 'moved' => []];
        $roleId = DB::table('xlr8_admin_designation')->where('code', self::CODE)->value('id');
        if ($roleId === null) {
            $roleId = DB::table('xlr8_admin_designation')->insertGetId([
                'code' => self::CODE, 'name' => self::NAME, 'guard_name' => 'web', 'hierarchy_level' => 0, 'rank' => 0,
                'is_top_mgmt' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $note['created'] = true;
        }
        $sourceIds = DB::table('xlr8_admin_designation')->whereIn('code', self::COPY_FROM)->pluck('id');
        $permissionIds = DB::table('xlr8_iam_role_has_permissions')->whereIn('role_id', $sourceIds)->distinct()->pluck('permission_id');
        foreach ($permissionIds as $permissionId) {
            DB::table('xlr8_iam_role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }

        $userClass = config('auth.providers.users.model', 'App\\Models\\User');
        foreach (self::EMPLOYEES as $code) {
            $employee = DB::table('xlr8_admin_employee')->where('code', $code)->whereNull('deleted_at')->first();
            if ($employee === null || $employee->designation_code === self::CODE) {
                continue;
            }
            $userId = DB::table('users')->where('emp_code', $code)->value('id');
            $oldRoles = $userId === null ? [] : DB::table('xlr8_iam_model_has_roles')
                ->where('model_type', $userClass)->where('model_id', $userId)->pluck('role_id')->all();
            $note['moved'][] = ['code' => $code, 'designation' => $employee->designation_code, 'user_id' => $userId, 'roles' => $oldRoles];

            DB::table('xlr8_admin_employee')->where('code', $code)
                ->update(['designation_code' => self::CODE, 'desig_code' => self::CODE, 'updated_at' => now()]);
            if ($userId !== null) {
                DB::table('xlr8_iam_model_has_roles')->where('model_type', $userClass)->where('model_id', $userId)->delete();
                DB::table('xlr8_iam_model_has_roles')->insert(['role_id' => $roleId, 'model_type' => $userClass, 'model_id' => $userId]);
            }
            if (Schema::hasTable('xlr8_admin_employee_history')) {
                $this->journey($employee, self::CODE, 'DEC-311: moved to Customer Experience Head');
            }
        }
        Storage::disk('local')->put($this->notePath(), (string) json_encode($note));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $note = Storage::disk('local')->exists($this->notePath()) ? (array) json_decode((string) Storage::disk('local')->get($this->notePath()), true) : [];
        $userClass = config('auth.providers.users.model', 'App\\Models\\User');
        foreach ($note['moved'] ?? [] as $moved) {
            $employee = DB::table('xlr8_admin_employee')->where('code', $moved['code'])->first();
            if ($employee === null) {
                continue;
            }
            DB::table('xlr8_admin_employee')->where('code', $moved['code'])
                ->update(['designation_code' => $moved['designation'], 'desig_code' => $moved['designation'], 'updated_at' => now()]);
            if ($moved['user_id'] !== null) {
                DB::table('xlr8_iam_model_has_roles')->where('model_type', $userClass)->where('model_id', $moved['user_id'])->delete();
                foreach ($moved['roles'] as $roleId) {
                    DB::table('xlr8_iam_model_has_roles')->insert(['role_id' => $roleId, 'model_type' => $userClass, 'model_id' => $moved['user_id']]);
                }
            }
            if (Schema::hasTable('xlr8_admin_employee_history')) {
                $this->journey($employee, (string) $moved['designation'], 'DEC-311 rolled back');
            }
        }
        if (($note['created'] ?? false) === true) {
            $roleId = DB::table('xlr8_admin_designation')->where('code', self::CODE)->value('id');
            if ($roleId !== null && ! DB::table('xlr8_admin_employee')->where('designation_code', self::CODE)->exists()) {
                DB::table('xlr8_iam_role_has_permissions')->where('role_id', $roleId)->delete();
                DB::table('xlr8_admin_designation')->where('id', $roleId)->delete();
            }
        }
        Storage::disk('local')->delete($this->notePath());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Close the open journey row and open one with the new designation (as `EmployeeJourneyService::recordChange()`). */
    private function journey(object $employee, string $designation, string $notes): void
    {
        $today = now()->startOfDay();
        DB::table('xlr8_admin_employee_history')->where('emp_code', $employee->code)->whereNull('effective_to')
            ->update(['effective_to' => $today->copy()->subDay(), 'updated_at' => now()]);
        DB::table('xlr8_admin_employee_history')->insert([
            'emp_code' => $employee->code, 'person_code' => $employee->person_code, 'designation_code' => $designation,
            'primary_branch_code' => $employee->primary_branch_code, 'primary_loc_code' => $employee->primary_loc_code,
            'primary_dept_code' => $employee->primary_dept_code, 'primary_div_code' => $employee->primary_div_code,
            'vertical_code' => $employee->vertical_code, 'segment_code' => $employee->segment_code,
            'sub_segment_code' => $employee->sub_segment_code, 'reporting_manager_code' => $employee->reporting_manager_code,
            'effective_from' => $today, 'effective_to' => null, 'change_reason' => 'designation_change', 'notes' => $notes,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function notePath(): string
    {
        return 'private/migration-backups/dec288-'.DB::getDatabaseName().'.json';
    }
};
