<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-294 (owner 17-11): the updated service workbook from Sarathi — RO Billed gains the highlighted totals
 * (`xlr8_oem_svc_bills`), WAO / WAC the DATE column (`xlr8_oem_svc_wap_feedback.feedback_date`), and the Concerns sheet
 * gets its table (`xlr8_oem_svc_concerns`, the 26 highlighted columns — same conventions as DEC-267). down() removes
 * them.
 */
return new class extends Migration
{
    /** The RO Billed totals added. */
    private const BILL_TOTALS = [
        'mfg_parts_total', 'local_parts_total', 'oil_consumables_total', 'maxi_care_total', 'mfg_accessories_total',
        'local_accessories_total', 'maximile_total', 'inhouse_labour_total', 'out_labour_total', 'total_amount',
    ];

    public function up(): void
    {
        if (Schema::hasTable('xlr8_oem_svc_bills')) {
            Schema::table('xlr8_oem_svc_bills', function (Blueprint $t) {
                foreach (self::BILL_TOTALS as $column) {
                    if (! Schema::hasColumn('xlr8_oem_svc_bills', $column)) {
                        $t->decimal($column, 15, 2)->nullable();
                    }
                }
            });
        }
        if (Schema::hasTable('xlr8_oem_svc_wap_feedback') && ! Schema::hasColumn('xlr8_oem_svc_wap_feedback', 'feedback_date')) {
            Schema::table('xlr8_oem_svc_wap_feedback', function (Blueprint $t) {
                $t->date('feedback_date')->nullable();
                $t->index('feedback_date');
            });
        }

        // Sarathi customer concerns (Concerns sheet)
        if (! Schema::hasTable('xlr8_oem_svc_concerns')) {
            Schema::create('xlr8_oem_svc_concerns', function (Blueprint $t) {
                $t->id();
                $t->string('case_record_type', 60)->nullable();
                $t->string('binning_record_type', 60)->nullable();
                $t->string('dms_case_no', 30)->nullable();
                $t->text('ccrm_remark')->nullable();
                $t->string('dealer_location', 100)->nullable();
                $t->string('dealer_location_code', 20)->nullable();
                $t->string('concern_source', 60)->nullable();
                $t->string('status', 30)->nullable();
                $t->string('satisfaction_status', 60)->nullable();
                $t->dateTime('opened_at')->nullable();
                $t->dateTime('assigned_at')->nullable();
                $t->dateTime('l1lc_at')->nullable();
                $t->dateTime('closed_at')->nullable();
                $t->decimal('assignment_tat_hours', 15, 3)->nullable();
                $t->decimal('closure_tat_days', 15, 3)->nullable();
                $t->decimal('l1lc_tat_hours', 15, 3)->nullable();
                $t->string('repair_order', 30)->nullable();
                $t->string('category', 100)->nullable();
                $t->string('sub_category', 100)->nullable();
                $t->string('concern_description', 255)->nullable();
                $t->text('voice_of_customer')->nullable();
                $t->string('cause', 255)->nullable();
                $t->text('dealer_action_taken')->nullable();
                $t->string('product_name', 100)->nullable();
                $t->string('segment_code', 60)->nullable();
                $t->string('registration_number', 30)->nullable();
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
                $t->index('dms_case_no');
                $t->index('repair_order');
                $t->index('opened_at');
                $t->index('branch_code');
                $t->index('location_code');
                $t->index('import_log_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('xlr8_oem_svc_concerns');
        if (Schema::hasColumn('xlr8_oem_svc_wap_feedback', 'feedback_date')) {
            Schema::table('xlr8_oem_svc_wap_feedback', function (Blueprint $t) {
                $t->dropIndex(['feedback_date']);
                $t->dropColumn('feedback_date');
            });
        }
        if (Schema::hasTable('xlr8_oem_svc_bills')) {
            Schema::table('xlr8_oem_svc_bills', function (Blueprint $t) {
                foreach (self::BILL_TOTALS as $column) {
                    if (Schema::hasColumn('xlr8_oem_svc_bills', $column)) {
                        $t->dropColumn($column);
                    }
                }
            });
        }
    }
};
