<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-144 (GPS phase G4): official runs of staff vehicles `xlr8_flt_official_runs`; exact custody times on assignments
 * (`starts_at` / `ends_at`); IAM process `FLT.STAF` with `flt.staf.run` / `flt.staf.vw`, granted to superadmin only.
 * Guarded and idempotent; down() drops only what this migration added.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'flt.staf.run' => 'Switch the staff vehicle you hold between personal and official use (Fleet).',
        'flt.staf.vw' => 'See official runs and the monthly personal / official km of staff vehicles (Fleet).',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_flt_official_runs')) {
            Schema::create('xlr8_flt_official_runs', function (Blueprint $table) {
                $table->id();
                $table->string('run_no', 20)->unique();
                $table->unsignedBigInteger('vehicle_id')->index();
                $table->unsignedBigInteger('user_id')->index()->comment('the custodian (staff user)');
                $table->string('status', 10)->default('OPEN')->index()->comment('OPEN, CLOSED');
                $table->string('start_location', 150);
                $table->string('destination', 150);
                $table->string('purpose', 500);
                $table->dateTime('start_at');
                $table->decimal('start_lat', 10, 7)->nullable();
                $table->decimal('start_lng', 10, 7)->nullable();
                $table->dateTime('end_at')->nullable();
                $table->decimal('end_lat', 10, 7)->nullable();
                $table->decimal('end_lng', 10, 7)->nullable();
                $table->decimal('distance_km', 10, 2)->nullable();
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['vehicle_id', 'status']);
                $table->index(['user_id', 'start_at']);
            });
        }

        if (Schema::hasTable('xlr8_flt_assignments') && ! Schema::hasColumn('xlr8_flt_assignments', 'starts_at')) {
            Schema::table('xlr8_flt_assignments', function (Blueprint $table) {
                $table->dateTime('starts_at')->nullable()->after('valid_to')->comment('exact custody start (DEC-144)');
                $table->dateTime('ends_at')->nullable()->after('starts_at')->comment('exact custody end (DEC-144)');
            });
        }

        if (Schema::hasTable('xlr8_iam_permissions') && Schema::hasTable('xlr8_iam_process')) {
            $now = now();
            if (! DB::table('xlr8_iam_process')->where('module_code', 'FLT')->where('code', 'STAF')->exists()) {
                DB::table('xlr8_iam_process')->insert(['module_code' => 'FLT', 'code' => 'STAF', 'name' => 'Staff Vehicles',
                    'description' => 'Personal / official use of staff vehicles and the monthly split', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
            $superadmin = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');
            foreach (self::PERMISSIONS as $name => $description) {
                $row = ['name' => $name, 'guard_name' => 'web', 'module_code' => 'FLT', 'process_code' => 'STAF', 'created_at' => $now, 'updated_at' => $now];
                if (Schema::hasColumn('xlr8_iam_permissions', 'description')) {
                    $row['description'] = $description;
                }
                $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id')
                    ?? DB::table('xlr8_iam_permissions')->insertGetId($row);
                if ($superadmin && ! DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->where('role_id', $superadmin)->exists()) {
                    DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $superadmin]);
                }
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_iam_permissions')) {
            foreach (array_keys(self::PERMISSIONS) as $name) {
                $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id');
                if ($id) {
                    DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->delete();
                    DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->delete();
                    DB::table('xlr8_iam_permissions')->where('id', $id)->delete();
                }
            }
            DB::table('xlr8_iam_process')->where('module_code', 'FLT')->where('code', 'STAF')->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
        if (Schema::hasTable('xlr8_flt_assignments') && Schema::hasColumn('xlr8_flt_assignments', 'starts_at')) {
            Schema::table('xlr8_flt_assignments', fn (Blueprint $table) => $table->dropColumn(['starts_at', 'ends_at']));
        }
        Schema::dropIfExists('xlr8_flt_official_runs');   // created by this migration (new table, not a live one)
    }
};
