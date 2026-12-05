<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-140 (GPS phase G2): the position log `xlr8_flt_positions` (append-only, unique per provider + event id), the
 * device's last status on `xlr8_flt_devices`, and IAM process `FLT.LIVE` with `flt.live.vw` (superadmin only).
 */
return new class extends Migration
{
    private const STATUS_COLUMNS = ['last_seen_at', 'last_lat', 'last_lng', 'last_speed_kmh', 'last_moving', 'last_ignition', 'last_odometer_km'];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_flt_positions')) {
            Schema::create('xlr8_flt_positions', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 30);
                $table->string('event_id', 120);
                $table->unsignedBigInteger('device_row_id')->index()->comment('xlr8_flt_devices.id');
                $table->unsignedBigInteger('vehicle_id')->index();
                $table->string('event_type', 20)->default('POSITION');
                $table->dateTime('recorded_at')->index();
                $table->decimal('lat', 10, 7)->nullable();
                $table->decimal('lng', 10, 7)->nullable();
                $table->decimal('speed_kmh', 6, 2)->nullable();
                $table->boolean('moving')->nullable();
                $table->boolean('ignition')->nullable();
                $table->decimal('odometer_km', 12, 2)->nullable();
                $table->timestamp('created_at')->nullable();
                $table->unique(['provider', 'event_id']);
                $table->index(['vehicle_id', 'recorded_at']);
            });
        }

        if (Schema::hasTable('xlr8_flt_devices') && ! Schema::hasColumn('xlr8_flt_devices', 'last_seen_at')) {
            Schema::table('xlr8_flt_devices', function (Blueprint $table) {
                $table->dateTime('last_seen_at')->nullable()->after('removed_at');
                $table->decimal('last_lat', 10, 7)->nullable()->after('last_seen_at');
                $table->decimal('last_lng', 10, 7)->nullable()->after('last_lat');
                $table->decimal('last_speed_kmh', 6, 2)->nullable()->after('last_lng');
                $table->boolean('last_moving')->nullable()->after('last_speed_kmh');
                $table->boolean('last_ignition')->nullable()->after('last_moving');
                $table->decimal('last_odometer_km', 12, 2)->nullable()->after('last_ignition');
            });
        }

        if (Schema::hasTable('xlr8_iam_permissions') && Schema::hasTable('xlr8_iam_process')) {
            $now = now();
            if (! DB::table('xlr8_iam_process')->where('module_code', 'FLT')->where('code', 'LIVE')->exists()) {
                DB::table('xlr8_iam_process')->insert(['module_code' => 'FLT', 'code' => 'LIVE', 'name' => 'Fleet Live Tracking',
                    'description' => 'Live GPS status of fleet vehicles', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
            $row = ['name' => 'flt.live.vw', 'guard_name' => 'web', 'module_code' => 'FLT', 'process_code' => 'LIVE', 'created_at' => $now, 'updated_at' => $now];
            if (Schema::hasColumn('xlr8_iam_permissions', 'description')) {
                $row['description'] = 'See the live GPS status of fleet vehicles (all in scope with flt.fveh.vw, else the ones you monitor) (Fleet).';
            }
            $id = DB::table('xlr8_iam_permissions')->where('name', 'flt.live.vw')->where('guard_name', 'web')->value('id')
                ?? DB::table('xlr8_iam_permissions')->insertGetId($row);
            $superadmin = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');
            if ($superadmin && ! DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->where('role_id', $superadmin)->exists()) {
                DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $superadmin]);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_iam_permissions')) {
            $id = DB::table('xlr8_iam_permissions')->where('name', 'flt.live.vw')->where('guard_name', 'web')->value('id');
            if ($id) {
                DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->delete();
                DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->delete();
                DB::table('xlr8_iam_permissions')->where('id', $id)->delete();
            }
            DB::table('xlr8_iam_process')->where('module_code', 'FLT')->where('code', 'LIVE')->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
        if (Schema::hasTable('xlr8_flt_devices') && Schema::hasColumn('xlr8_flt_devices', 'last_seen_at')) {
            Schema::table('xlr8_flt_devices', fn (Blueprint $table) => $table->dropColumn(self::STATUS_COLUMNS));
        }
        Schema::dropIfExists('xlr8_flt_positions');
    }
};
