<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-295 (owner 17-11): the tables of the service add-on Google sheets — Maxicare treatments
 * (`xlr8_svc_maxicare_treatments`, one row per Treatment Service + Chassis + Service RO Number) and the Shield / RSA plans
 * sold by the workshop (`xlr8_svc_shield_rsa`, one row per product + plan registration number). Columns = the sheets'
 * highlighted columns, the import run and sheet row, and the audit columns. No branch / location yet (owner 17-11).
 * down() drops them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('xlr8_svc_maxicare_treatments')) {
            Schema::create('xlr8_svc_maxicare_treatments', function (Blueprint $t) {
                $t->id();
                $t->string('mobile', 20)->nullable();
                $t->string('full_name', 150)->nullable();
                $t->string('role', 100)->nullable();
                $t->string('vertical', 50)->nullable();
                $t->string('segment', 50)->nullable();
                $t->string('working_location', 100)->nullable();
                $t->string('treatment_location', 100)->nullable();
                $t->string('cxm_name', 150)->nullable();
                $t->string('service_manager_name', 150)->nullable();
                $t->string('vehicle_model', 100)->nullable();
                $t->string('treatment_service', 150)->nullable();
                $t->string('chassis_number', 30)->nullable();
                $t->string('ro_number', 30)->nullable();
                $t->string('remarks', 500)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index(['chassis_number', 'ro_number'], 'svc_maxicare_chassis_ro_idx');
                $t->index('import_log_id');
            });
        }

        if (! Schema::hasTable('xlr8_svc_shield_rsa')) {
            Schema::create('xlr8_svc_shield_rsa', function (Blueprint $t) {
                $t->id();
                $t->string('product', 10);
                $t->string('chassis_number', 30)->nullable();
                $t->string('registration_number', 30)->nullable();
                $t->unsignedInteger('odometer_reading')->nullable();
                $t->string('category', 100)->nullable();
                $t->string('scheme', 100)->nullable();
                $t->decimal('amount', 15, 2)->nullable();
                $t->string('receipt_number', 50)->nullable();
                $t->date('receipt_date')->nullable();
                $t->string('sold_by_name', 150)->nullable();
                $t->string('sold_by_designation', 100)->nullable();
                $t->string('service_advisor', 150)->nullable();
                $t->string('service_advisor_name', 150)->nullable();
                $t->string('ser_adv_name', 150)->nullable();
                $t->string('plan_number', 50)->nullable();
                $t->date('plan_date')->nullable();
                $t->string('punched_by', 150)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index(['product', 'plan_number']);
                $t->index('chassis_number');
                $t->index('import_log_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('xlr8_svc_shield_rsa');
        Schema::dropIfExists('xlr8_svc_maxicare_treatments');
    }
};
