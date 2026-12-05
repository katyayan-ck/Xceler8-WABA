<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-139 (GPS phase G1): the fleet foundation tables — fleet vehicles, their GPS devices, the user ↔ vehicle ↔ role
 * assignments and the odometer readings. Code-based links where a master exists (branch / location / variant codes),
 * ids inside the module; the six audit columns and soft delete on every table; no SQL foreign keys (project rule).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('xlr8_flt_vehicles')) {
            Schema::create('xlr8_flt_vehicles', function (Blueprint $table) {
                $table->id();
                $table->string('chassis_no', 30)->unique();
                $table->string('registration_no', 20)->nullable()->index();
                $table->string('make', 50);
                $table->string('model_name', 100);
                $table->string('variant_name', 100)->nullable();
                $table->string('variant_code', 40)->nullable()->index()->comment('optional link to the vehicle catalogue (DEC-137 Q2)');
                $table->string('colour', 50)->nullable();
                $table->string('fastag_no', 30)->nullable();
                $table->string('category', 10)->index()->comment('TD = test drive, STAFF = staff vehicle');
                $table->string('status', 10)->default('ACTIVE')->index()->comment('ACTIVE, WORKSHOP, RETIRED');
                $table->string('branch_code', 10)->index();
                $table->string('location_code', 100)->nullable()->index();
                $table->unsignedInteger('fitment_odometer')->default(0)->comment('km at GPS fitment');
                $table->unsignedInteger('current_odometer')->default(0);
                $table->dateTime('current_odometer_at')->nullable();
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('xlr8_flt_devices')) {
            Schema::create('xlr8_flt_devices', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vehicle_id')->index();
                $table->string('provider', 30)->comment('GPS driver key (DEC-137 Q8)');
                $table->string('device_id', 60)->index()->comment("the provider's device id");
                $table->string('imei', 20)->nullable();
                $table->string('sim_no', 20)->nullable();
                $table->date('fitted_on')->nullable();
                $table->unsignedInteger('fitment_odometer')->nullable();
                $table->dateTime('removed_at')->nullable()->index();
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('xlr8_flt_assignments')) {
            Schema::create('xlr8_flt_assignments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vehicle_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('role', 5)->comment('TDC = test drive champion, MON = monitor, STF = staff user / custodian');
                $table->date('valid_from');
                $table->date('valid_to')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['vehicle_id', 'role', 'is_active']);
            });
        }

        if (! Schema::hasTable('xlr8_flt_odometer_readings')) {
            Schema::create('xlr8_flt_odometer_readings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vehicle_id')->index();
                $table->unsignedInteger('reading');
                $table->dateTime('read_at');
                $table->string('source', 10)->default('MANUAL')->comment('MANUAL, FITMENT, HANDOVER, TRIP');
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('xlr8_flt_odometer_readings');
        Schema::dropIfExists('xlr8_flt_assignments');
        Schema::dropIfExists('xlr8_flt_devices');
        Schema::dropIfExists('xlr8_flt_vehicles');
    }
};
