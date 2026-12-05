<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-142 (GPS phase G3, part 1): test-drive trips `xlr8_flt_trips`; the test-drive table gets its trip, location,
 * tehsil and feedback status (FRS FLT-TRP, §6); IAM process `FLT.TRIP` with `flt.trip.vw` / `flt.trip.run`, granted to
 * superadmin only. Guarded and idempotent; down() drops only what this migration added.
 */
return new class extends Migration
{
    private const TD_COLUMNS = ['fleet_trip_id', 'td_location', 'tehsil', 'feedback_status'];

    private const PERMISSIONS = [
        'flt.trip.vw' => 'See test-drive trips and their test drives, evidence and distances (Fleet).',
        'flt.trip.run' => 'Start and close test-drive trips and their test drives on vehicles you are the test drive champion of (Fleet).',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_flt_trips')) {
            Schema::create('xlr8_flt_trips', function (Blueprint $table) {
                $table->id();
                $table->string('trip_no', 20)->unique();
                $table->unsignedBigInteger('vehicle_id')->index();
                $table->unsignedBigInteger('user_id')->index()->comment('the test drive champion');
                $table->string('status', 10)->default('OPEN')->index()->comment('OPEN, CLOSED');
                $table->string('start_tehsil', 100);
                $table->dateTime('start_at');
                $table->unsignedInteger('start_odometer');
                $table->decimal('start_gps_odometer', 12, 2)->nullable();
                $table->decimal('start_lat', 10, 7)->nullable();
                $table->decimal('start_lng', 10, 7)->nullable();
                $table->string('end_tehsil', 100)->nullable();
                $table->dateTime('end_at')->nullable();
                $table->unsignedInteger('end_odometer')->nullable();
                $table->decimal('end_gps_odometer', 12, 2)->nullable();
                $table->decimal('end_lat', 10, 7)->nullable();
                $table->decimal('end_lng', 10, 7)->nullable();
                $table->decimal('td_distance_km', 10, 2)->nullable();
                $table->decimal('free_distance_km', 10, 2)->nullable();
                $table->decimal('total_distance_km', 10, 2)->nullable();
                $table->text('remarks')->nullable()->comment('vehicle use when the trip had no test drive (FLT-TRP-09)');
                $table->text('damage_remarks_start')->nullable();
                $table->text('damage_remarks_end')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['vehicle_id', 'status']);
                $table->index(['user_id', 'status']);
            });
        }

        if (Schema::hasTable('xlr8_crm_testdrive') && ! Schema::hasColumn('xlr8_crm_testdrive', 'fleet_trip_id')) {
            Schema::table('xlr8_crm_testdrive', function (Blueprint $table) {
                $table->unsignedBigInteger('fleet_trip_id')->nullable()->index()->after('enquiry_no')->comment('xlr8_flt_trips.id (DEC-142)');
                $table->string('td_location', 150)->nullable()->after('fleet_trip_id');
                $table->string('tehsil', 100)->nullable()->after('td_location');
                $table->string('feedback_status', 20)->nullable()->after('tehsil')->comment('PENDING, ANSWERED (DEC-142)');
            });
        }

        if (Schema::hasTable('xlr8_iam_permissions') && Schema::hasTable('xlr8_iam_process')) {
            $now = now();
            if (! DB::table('xlr8_iam_process')->where('module_code', 'FLT')->where('code', 'TRIP')->exists()) {
                DB::table('xlr8_iam_process')->insert(['module_code' => 'FLT', 'code' => 'TRIP', 'name' => 'Test Drive Trips',
                    'description' => 'Test-drive trips with evidence, test drives and distances', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
            $superadmin = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');
            foreach (self::PERMISSIONS as $name => $description) {
                $row = ['name' => $name, 'guard_name' => 'web', 'module_code' => 'FLT', 'process_code' => 'TRIP', 'created_at' => $now, 'updated_at' => $now];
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
            DB::table('xlr8_iam_process')->where('module_code', 'FLT')->where('code', 'TRIP')->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
        if (Schema::hasTable('xlr8_crm_testdrive') && Schema::hasColumn('xlr8_crm_testdrive', 'fleet_trip_id')) {
            Schema::table('xlr8_crm_testdrive', fn (Blueprint $table) => $table->dropColumn(self::TD_COLUMNS));
        }
        Schema::dropIfExists('xlr8_flt_trips');   // created by this migration (new table, not a live one)
    }
};
