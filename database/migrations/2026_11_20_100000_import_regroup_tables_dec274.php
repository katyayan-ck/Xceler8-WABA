<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-296 (owner 19-11 / 20-11): the imports regrouped.
 *  - FS Claim removed completely ("thrash the fs claim import and table and everything related to it"):
 *    `xlr8_oem_svc_fs_claims` dropped with its header-registry rows (sheet OEM_SVC_FS_CLAIM).
 *  - The CRM Data workbook no longer has the Reference and WhatsApp sheets: their header-registry rows
 *    (ENQUIRY_REFERENCE / ENQUIRY_WHATSAPP) removed. The enquiries already stored are kept.
 *  - Concern Data (Sales page): `xlr8_oem_sls_pre_concerns`, `xlr8_oem_sls_post_concerns`,
 *    `xlr8_oem_sls_itc_interactions` — the highlighted columns of the Pre Sales, Post Sales and ITC sheets, with branch /
 *    location (DEC-071), the import run and sheet row and the audit columns.
 *  - Live Booking: `xlr8_crm_live_booking`, the columns of `xlr8_crm_booking` (emptied and loaded again on every upload).
 *
 * down() drops the new tables, recreates `xlr8_oem_svc_fs_claims` empty (its rows and the registry rows are not
 * restored — the registry rows come back when the Workbook headers screen registers the code-defined sheets).
 */
return new class extends Migration
{
    /** Header-registry sheets that no longer exist. */
    private const RETIRED_SHEETS = ['OEM_SVC_FS_CLAIM', 'ENQUIRY_REFERENCE', 'ENQUIRY_WHATSAPP'];

    public function up(): void
    {
        Schema::dropIfExists('xlr8_oem_svc_fs_claims');   // owner 19-11: removed completely (DEC-296)
        if (Schema::hasTable('xlr8_vehicle_pricing_sheet_headers')) {
            DB::table('xlr8_vehicle_pricing_sheet_headers')->whereIn('sheet_code', self::RETIRED_SHEETS)->delete();
        }

        if (! Schema::hasTable('xlr8_oem_sls_pre_concerns')) {
            Schema::create('xlr8_oem_sls_pre_concerns', function (Blueprint $t) {
                $t->id();
                $t->string('location_name', 100)->nullable();
                $t->string('cccf_number', 30)->nullable();
                $t->date('cccf_date')->nullable();
                $t->string('model_group', 100)->nullable();
                $t->string('customer_name', 150)->nullable();
                $t->string('mobile', 20)->nullable();
                $t->date('dealer_closed_date')->nullable();
                $t->date('crm_closed_date')->nullable();
                $t->string('dealer_status', 30)->nullable();
                $t->string('ccrm_status', 30)->nullable();
                $t->text('dealer_remarks')->nullable();
                $t->text('ccrm_remarks')->nullable();
                $t->date('reopen_date')->nullable();
                $t->text('reopen_remarks')->nullable();
                $t->string('category', 100)->nullable();
                $t->string('sub_category', 100)->nullable();
                $t->string('concern_detail', 255)->nullable();
                $t->string('cause', 255)->nullable();
                $t->text('binning_attribute')->nullable();
                $t->text('concern_description')->nullable();
                $t->text('action_taken')->nullable();
                $t->text('action_recommended')->nullable();
                $t->string('concern_status', 60)->nullable();
                $t->date('closed_on')->nullable();
                $this->bookkeeping($t);
                $t->index('cccf_number');
                $t->index('cccf_date');
            });
        }

        if (! Schema::hasTable('xlr8_oem_sls_post_concerns')) {
            Schema::create('xlr8_oem_sls_post_concerns', function (Blueprint $t) {
                $t->id();
                $t->string('cccf_number', 30)->nullable();
                $t->string('branch', 100)->nullable();
                $t->date('cccf_date')->nullable();
                $t->string('cccf_source', 60)->nullable();
                $t->string('customer_name', 150)->nullable();
                $t->string('registration_number', 30)->nullable();
                $t->string('chassis_number', 30)->nullable();
                $t->string('model_group', 100)->nullable();
                $t->string('model_variant', 100)->nullable();
                $t->string('dealer_status', 30)->nullable();
                $t->date('dealer_closed_date')->nullable();
                $t->string('reopened', 10)->nullable();
                $t->text('reopen_remarks')->nullable();
                $t->string('ccrm_status', 30)->nullable();
                $t->text('ccrm_remarks')->nullable();
                $t->string('binning_category', 100)->nullable();
                $t->string('binning_attributes', 255)->nullable();
                $t->text('voice_of_customer')->nullable();
                $t->text('action_taken')->nullable();
                $t->text('root_cause')->nullable();
                $t->string('concern_status', 60)->nullable();
                $t->date('closed_on')->nullable();
                $t->string('secondary_root_cause', 255)->nullable();
                $t->text('concern_description')->nullable();
                $t->dateTime('followup_date')->nullable();
                $t->string('followup_mode', 30)->nullable();
                $t->string('location_name', 100)->nullable();
                $t->string('doc_status', 30)->nullable();
                $this->bookkeeping($t);
                $t->index('cccf_number');
                $t->index('cccf_date');
                $t->index('chassis_number');
            });
        }

        if (! Schema::hasTable('xlr8_oem_sls_itc_interactions')) {
            Schema::create('xlr8_oem_sls_itc_interactions', function (Blueprint $t) {
                $t->id();
                $t->string('interaction_id', 30)->nullable();
                $t->date('log_date')->nullable();
                $t->string('interaction_status', 30)->nullable();
                $t->string('interaction_purpose', 100)->nullable();
                $t->string('customer_name', 150)->nullable();
                $t->string('contact_number', 20)->nullable();
                $t->string('model_group', 100)->nullable();
                $t->string('registration_number', 30)->nullable();
                $t->text('remarks')->nullable();
                $this->bookkeeping($t);
                $t->index('interaction_id');
                $t->index('log_date');
            });
        }

        // Live Booking: the columns of xlr8_crm_booking (same import columns, same write rules)
        if (! Schema::hasTable('xlr8_crm_live_booking')) {
            Schema::create('xlr8_crm_live_booking', function (Blueprint $t) {
                $t->id();
                $t->string('x8_booking_no', 50)->nullable();
                $t->string('x8_quotation_no', 50)->nullable();
                $t->string('x8_enq_no', 50)->nullable();
                $t->string('booking_number', 50);
                $t->date('booking_date');
                $t->string('sc_mile_id', 50)->nullable();
                $t->string('status', 50);
                $t->date('cancellation_date')->nullable();
                $t->string('oem_code', 50);
                $t->string('customer_code', 50);
                $t->string('customer_name', 100);
                $t->string('customer_address', 500);
                $t->string('customer_city', 50)->nullable();
                $t->string('customer_tehsil', 50)->nullable();
                $t->string('customer_district', 50)->nullable();
                $t->string('customer_pan', 50)->nullable();
                $t->string('customer_tan', 50)->nullable();
                $t->string('customer_aadhar', 50)->nullable();
                $t->string('invoice_no', 50)->nullable();
                $t->string('evaluation_no', 50)->nullable();
                $t->string('so_no', 50)->nullable();
                $t->string('otf_no', 50)->nullable();
                $t->integer('is_active')->default(1);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->index('booking_number', 'idx_live_otf_booking_number');
                $t->index('x8_enq_no', 'idx_live_otf_x8_enq_no');
                $t->index('x8_booking_no', 'idx_live_otf_x8_booking_no');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('xlr8_crm_live_booking');
        Schema::dropIfExists('xlr8_oem_sls_itc_interactions');
        Schema::dropIfExists('xlr8_oem_sls_post_concerns');
        Schema::dropIfExists('xlr8_oem_sls_pre_concerns');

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
    }

    /** Branch / channel / location (DEC-071), the import run and sheet row, and the audit columns of an OEM table. */
    private function bookkeeping(Blueprint $t): void
    {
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
        $t->index('branch_code');
        $t->index('location_code');
        $t->index('import_log_id');
    }
};
