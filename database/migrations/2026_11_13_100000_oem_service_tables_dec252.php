<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-267: the tables of the OEM service workbook from Sarathi (RO Open, Lab, RO Billed, PIR, PRR, FS Claim, PRO,
 * WAO / WAC). Columns = the owner's listed columns of each sheet (`App\Services\Sales\OemReports\OemSheets`), plus
 * `source` on the WAO / WAC table, the derived branch / channel / location codes, the import run and row, and the
 * audit columns. No unique key yet (owner 13-11: every upload adds its rows). down() drops them.
 */
return new class extends Migration
{
    /** The tables created here (dropped by down()). */
    private const TABLES = [
        'xlr8_oem_svc_ro_open', 'xlr8_oem_svc_labour', 'xlr8_oem_svc_bills', 'xlr8_oem_svc_part_issues',
        'xlr8_oem_svc_part_returns', 'xlr8_oem_svc_fs_claims', 'xlr8_oem_svc_pending_ros', 'xlr8_oem_svc_wap_feedback',
    ];

    public function up(): void
    {
        // Sarathi RO Open
        if (! Schema::hasTable('xlr8_oem_svc_ro_open')) {
            Schema::create('xlr8_oem_svc_ro_open', function (Blueprint $t) {
                $t->id();
                $t->string('dealer_location', 100)->nullable();
                $t->string('dms_location_code', 20)->nullable();
                $t->string('dealer_code', 20)->nullable();
                $t->string('ro_number', 30)->nullable();
                $t->date('ro_date')->nullable();
                $t->date('ro_closed_date')->nullable();
                $t->string('ro_source', 50)->nullable();
                $t->string('service_category', 60)->nullable();
                $t->string('service_type', 60)->nullable();
                $t->string('registration_number', 30)->nullable();
                $t->string('chassis_number', 30)->nullable();
                $t->string('model_name', 100)->nullable();
                $t->string('customer_name', 150)->nullable();
                $t->string('customer_type', 50)->nullable();
                $t->string('service_advisor', 100)->nullable();
                $t->integer('odometer_reading')->nullable();
                $t->string('status', 30)->nullable();
                $t->date('warranty_start_date')->nullable();
                $t->string('wap_indicator', 20)->nullable();
                $t->string('vehicle_hold_reason', 150)->nullable();
                $t->string('carryover_reason', 150)->nullable();
                $t->string('carryover_remarks', 500)->nullable();
                $t->string('revisit', 10)->nullable();
                $t->string('repeat_ro_indicator', 10)->nullable();
                $t->string('repeat_reason', 255)->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->string('location_code', 25)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index('ro_number');
                $t->index('chassis_number');
                $t->index('branch_code');
                $t->index('location_code');
                $t->index('import_log_id');
            });
        }

        // Sarathi labour lines (Lab)
        if (! Schema::hasTable('xlr8_oem_svc_labour')) {
            Schema::create('xlr8_oem_svc_labour', function (Blueprint $t) {
                $t->id();
                $t->string('ro_number', 30)->nullable();
                $t->string('fqc_name', 100)->nullable();
                $t->string('labour_group', 30)->nullable();
                $t->string('labour_code', 30)->nullable();
                $t->string('labour_group_description', 150)->nullable();
                $t->string('labour_description', 255)->nullable();
                $t->string('billable_type', 50)->nullable();
                $t->string('first_technician', 100)->nullable();
                $t->string('last_technician', 100)->nullable();
                $t->decimal('amount_without_tax', 15, 2)->nullable();
                $t->decimal('discount_amount', 15, 2)->nullable();
                $t->decimal('total_amount', 15, 2)->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->string('location_code', 25)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index('ro_number');
                $t->index('branch_code');
                $t->index('location_code');
                $t->index('import_log_id');
            });
        }

        // Sarathi service bills (RO Billed)
        if (! Schema::hasTable('xlr8_oem_svc_bills')) {
            Schema::create('xlr8_oem_svc_bills', function (Blueprint $t) {
                $t->id();
                $t->string('bill_no', 30)->nullable();
                $t->string('bill_status', 30)->nullable();
                $t->string('bill_type', 30)->nullable();
                $t->dateTime('bill_date')->nullable();
                $t->string('ro_number', 30)->nullable();
                $t->string('credit_note_number', 30)->nullable();
                $t->date('credit_note_date')->nullable();
                $t->string('sa_name', 100)->nullable();
                $t->string('customer_name', 150)->nullable();
                $t->decimal('bill_amount', 15, 2)->nullable();
                $t->string('bill_created_by', 100)->nullable();
                $t->string('bill_cancelled_by', 100)->nullable();
                $t->date('cancelled_date')->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->string('location_code', 25)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index('ro_number');
                $t->index('bill_no');
                $t->index('branch_code');
                $t->index('location_code');
                $t->index('import_log_id');
            });
        }

        // Sarathi part issue register (PIR)
        if (! Schema::hasTable('xlr8_oem_svc_part_issues')) {
            Schema::create('xlr8_oem_svc_part_issues', function (Blueprint $t) {
                $t->id();
                $t->date('pr_created_date')->nullable();
                $t->string('dealer_location_name', 100)->nullable();
                $t->string('dealer_location_code', 20)->nullable();
                $t->string('record_type_name', 60)->nullable();
                $t->string('store', 100)->nullable();
                $t->string('ro_status', 30)->nullable();
                $t->string('ro_number', 30)->nullable();
                $t->string('part_number', 40)->nullable();
                $t->string('part_description', 255)->nullable();
                $t->string('part_category', 60)->nullable();
                $t->string('part_product_division', 100)->nullable();
                $t->decimal('quantity_requested', 15, 3)->nullable();
                $t->decimal('quantity_issued', 15, 3)->nullable();
                $t->decimal('discount_amount', 15, 2)->nullable();
                $t->decimal('total_price', 15, 2)->nullable();
                $t->decimal('gndp_price', 15, 2)->nullable();
                $t->decimal('landed_cost', 15, 2)->nullable();
                $t->string('billable_type', 50)->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->string('location_code', 25)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index('ro_number');
                $t->index('part_number');
                $t->index('branch_code');
                $t->index('location_code');
                $t->index('import_log_id');
            });
        }

        // Sarathi part return register (PRR)
        if (! Schema::hasTable('xlr8_oem_svc_part_returns')) {
            Schema::create('xlr8_oem_svc_part_returns', function (Blueprint $t) {
                $t->id();
                $t->date('return_invoice_date')->nullable();
                $t->string('dealer_location_name', 100)->nullable();
                $t->string('ro_number', 30)->nullable();
                $t->string('part_category', 60)->nullable();
                $t->string('product_description', 255)->nullable();
                $t->string('part_number', 40)->nullable();
                $t->string('order_number', 30)->nullable();
                $t->decimal('total_return_quantity', 15, 3)->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->string('location_code', 25)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index('ro_number');
                $t->index('part_number');
                $t->index('branch_code');
                $t->index('location_code');
                $t->index('import_log_id');
            });
        }

        // Sarathi free-service claims (FS Claim)
        if (! Schema::hasTable('xlr8_oem_svc_fs_claims')) {
            Schema::create('xlr8_oem_svc_fs_claims', function (Blueprint $t) {
                $t->id();
                $t->string('claim_number', 30)->nullable();
                $t->string('status', 30)->nullable();
                $t->decimal('claim_amount', 15, 2)->nullable();
                $t->date('claim_date')->nullable();
                $t->string('acknowledgement_number', 40)->nullable();
                $t->string('ro_number', 30)->nullable();
                $t->date('ro_closed_date')->nullable();
                $t->decimal('total_price', 15, 2)->nullable();
                $t->decimal('igst_amount', 15, 2)->nullable();
                $t->decimal('tax_amount', 15, 2)->nullable();
                $t->string('credit_note_number', 30)->nullable();
                $t->date('credit_note_date')->nullable();
                $t->decimal('credited_amount', 15, 2)->nullable();
                $t->string('debit_note_number', 30)->nullable();
                $t->date('debit_note_date')->nullable();
                $t->decimal('debited_amount', 15, 2)->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->string('location_code', 25)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index('ro_number');
                $t->index('claim_number');
                $t->index('branch_code');
                $t->index('location_code');
                $t->index('import_log_id');
            });
        }

        // Sarathi pending ROs (PRO)
        if (! Schema::hasTable('xlr8_oem_svc_pending_ros')) {
            Schema::create('xlr8_oem_svc_pending_ros', function (Blueprint $t) {
                $t->id();
                $t->string('ro_number', 30)->nullable();
                $t->string('ro_status', 30)->nullable();
                $t->integer('days')->nullable();
                $t->string('pendency_reason', 255)->nullable();
                $t->string('pendency_remarks', 500)->nullable();
                $t->string('sap_no', 255)->nullable();
                $t->string('tar_no', 255)->nullable();
                $t->string('so_date', 255)->nullable();
                $t->string('part_invoice_date', 255)->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->string('location_code', 25)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index('ro_number');
                $t->index('branch_code');
                $t->index('location_code');
                $t->index('import_log_id');
            });
        }

        // Sarathi WAP feedback after RO opening / closing (WAO / WAC)
        if (! Schema::hasTable('xlr8_oem_svc_wap_feedback')) {
            Schema::create('xlr8_oem_svc_wap_feedback', function (Blueprint $t) {
                $t->id();
                $t->string('source', 30);
                $t->string('dealer_name', 150)->nullable();
                $t->string('location_name', 100)->nullable();
                $t->string('segment', 60)->nullable();
                $t->string('model', 100)->nullable();
                $t->string('chassis_number', 30)->nullable();
                $t->string('ro_number', 30)->nullable();
                $t->string('employee_name', 100)->nullable();
                $t->integer('opening_happy')->nullable();
                $t->integer('opening_unhappy')->nullable();
                $t->integer('opening_no_response')->nullable();
                $t->integer('opening_no_response_2')->nullable();
                $t->integer('assistance_unhappy')->nullable();
                $t->integer('ros_closed')->nullable();
                $t->integer('closing_satisfied')->nullable();
                $t->integer('closing_dissatisfied')->nullable();
                $t->integer('closing_no_response')->nullable();
                $t->integer('assistance_dissatisfied')->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->string('location_code', 25)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index('source');
                $t->index('ro_number');
                $t->index('chassis_number');
                $t->index('branch_code');
                $t->index('location_code');
                $t->index('import_log_id');
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
