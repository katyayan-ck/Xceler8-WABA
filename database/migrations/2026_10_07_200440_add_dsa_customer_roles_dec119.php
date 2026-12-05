<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-119 (owner 07-10): roles are designations, one per user. Non-employee users get a role named after their user
 * type, assigned automatically on create / edit: DSA → role `DSA`, Customer → role `CUST`. Created without permissions;
 * the owner grants them on Org → Designation. Guarded: re-running never duplicates; down() removes only rows nobody uses.
 */
return new class extends Migration
{
    /** code => display name */
    private const ROLES = ['DSA' => 'DSA', 'CUST' => 'Customer'];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_admin_designation')) {
            return;
        }
        foreach (self::ROLES as $code => $name) {
            if (DB::table('xlr8_admin_designation')->where('code', $code)->exists()) {
                continue;
            }
            DB::table('xlr8_admin_designation')->insert([
                'code' => $code,
                'name' => $name,
                'guard_name' => 'web',
                'description' => "Role for {$name} user accounts (user type {$code}); assigned automatically (DEC-119).",
                'rank' => 0,
                'is_top_mgmt' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $this->assignToExistingUsers();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Owner 07-10: "auto assign it to the user of same type" — existing users too. Only users with NO role get one, so
     * nobody's access is replaced:
     * - DSA users (user_type DSA), and employees whose designation code is DSA (BUG-183 legacy rows), get role DSA;
     * - Customer users (user_type Cust) get role CUST.
     */
    private function assignToExistingUsers(): void
    {
        if (! Schema::hasTable('xlr8_iam_model_has_roles') || ! Schema::hasTable('users')) {
            return;
        }
        $roleIds = DB::table('xlr8_admin_designation')->whereIn('code', array_keys(self::ROLES))->pluck('id', 'code');
        $withRole = DB::table('xlr8_iam_model_has_roles')->where('model_type', 'App\Models\User')->pluck('model_id')->all();
        $dsaEmployees = Schema::hasTable('xlr8_admin_employee')
            ? DB::table('xlr8_admin_employee')->where('designation_code', 'DSA')->pluck('code')->all()
            : [];

        $targets = [
            'DSA' => DB::table('users')->whereNull('deleted_at')
                ->where(fn ($q) => $q->where('user_type', 'DSA')->orWhereIn('employee_code', $dsaEmployees))->pluck('id')->all(),
            'CUST' => DB::table('users')->whereNull('deleted_at')->where('user_type', 'Cust')->pluck('id')->all(),
        ];
        foreach ($targets as $code => $userIds) {
            if (! isset($roleIds[$code])) {
                continue;
            }
            foreach (array_diff($userIds, $withRole) as $userId) {
                DB::table('xlr8_iam_model_has_roles')->insert(['role_id' => $roleIds[$code], 'model_type' => 'App\Models\User', 'model_id' => $userId]);
                $withRole[] = $userId;
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_admin_designation')) {
            return;
        }
        foreach (array_keys(self::ROLES) as $code) {
            $id = DB::table('xlr8_admin_designation')->where('code', $code)->value('id');
            $inUse = $id && Schema::hasTable('xlr8_iam_model_has_roles')
                && DB::table('xlr8_iam_model_has_roles')->where('role_id', $id)->exists();
            if ($id && ! $inUse) {
                DB::table('xlr8_admin_designation')->where('id', $id)->delete();
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
