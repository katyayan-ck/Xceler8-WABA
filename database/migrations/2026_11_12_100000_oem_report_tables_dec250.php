<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-265: the tables of the OEM report workbooks (MIS Report; Retail / Billing / Claims). Columns = the highlighted
 * columns of each sheet (`App\Services\Sales\OemReports\OemSheets`), plus `source` where several sheets share a table,
 * the branch / channel / location codes derived from the OEM codes, the import run and row, and the audit columns.
 * Identifiers are text, money DECIMAL(15,2), Aadhaar / PAN encrypted with a blind index (DEC-216). down() drops them.
 */
return new class extends Migration
{
    /** The tables created here (dropped by down()). */
    private const TABLES = [
        'xlr8_oem_dealer_codes', 'xlr8_oem_credit_segments', 'xlr8_oem_funds', 'xlr8_oem_outstanding',
        'xlr8_oem_live_orders', 'xlr8_oem_retail_invoices', 'xlr8_oem_purchase_invoices', 'xlr8_oem_claims',
    ];

    public function up(): void
    {
        // OEM dealer codes (MIS Report → Rules A–C)
        if (! Schema::hasTable('xlr8_oem_dealer_codes')) {
            Schema::create('xlr8_oem_dealer_codes', function (Blueprint $t) {
                $t->id();
                $t->string('dealer_code', 20)->nullable();
                $t->string('branch', 60)->nullable();
                $t->string('channel', 20)->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index(['dealer_code'], 'xlr8_oem_dealer_codes_key_idx');
                $t->index('branch_code');
                $t->index('import_log_id');
            });
        }

        // OEM credit segments (MIS Report → Rules E–J)
        if (! Schema::hasTable('xlr8_oem_credit_segments')) {
            Schema::create('xlr8_oem_credit_segments', function (Blueprint $t) {
                $t->id();
                $t->string('credit_segment', 20)->nullable();
                $t->string('credit_segment_name', 150)->nullable();
                $t->string('category', 60)->nullable();
                $t->string('segment', 60)->nullable();
                $t->string('model', 100)->nullable();
                $t->string('finance_head', 60)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index(['credit_segment'], 'xlr8_oem_credit_segments_key_idx');
                $t->index('import_log_id');
            });
        }

        // OEM funds / credit limits (Funds LMM / AD / BEV)
        if (! Schema::hasTable('xlr8_oem_funds')) {
            Schema::create('xlr8_oem_funds', function (Blueprint $t) {
                $t->id();
                $t->string('source', 30);
                $t->string('dealer_code', 20)->nullable();
                $t->string('credit_segment', 20)->nullable();
                $t->string('credit_segment_name', 150)->nullable();
                $t->decimal('ledger_balance', 15, 2)->nullable();
                $t->decimal('credit_limit', 15, 2)->nullable();
                $t->date('valid_to')->nullable();
                $t->decimal('temp_credit_limit', 15, 2)->nullable();
                $t->date('temp_valid_to')->nullable();
                $t->date('resubmission_date')->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index(['source', 'dealer_code', 'credit_segment'], 'xlr8_oem_funds_key_idx');
                $t->index('branch_code');
                $t->index('import_log_id');
            });
        }

        // OEM outstanding by ageing (Spares / Accessories OS AD)
        if (! Schema::hasTable('xlr8_oem_outstanding')) {
            Schema::create('xlr8_oem_outstanding', function (Blueprint $t) {
                $t->id();
                $t->string('source', 30);
                $t->string('customer', 20)->nullable();
                $t->decimal('value', 15, 2)->nullable();
                $t->string('ageing_bucket', 30)->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index(['source', 'customer', 'ageing_bucket'], 'xlr8_oem_outstanding_key_idx');
                $t->index('branch_code');
                $t->index('import_log_id');
            });
        }

        // OEM live orders (Live Orders PV / CV / BEV / LMM)
        if (! Schema::hasTable('xlr8_oem_live_orders')) {
            Schema::create('xlr8_oem_live_orders', function (Blueprint $t) {
                $t->id();
                $t->string('source', 30);
                $t->string('dealer_code', 20)->nullable();
                $t->string('material', 30)->nullable();
                $t->string('status', 30)->nullable();
                $t->string('so_number', 30)->nullable();
                $t->string('material_group', 60)->nullable();
                $t->string('material_description', 150)->nullable();
                $t->string('customer_reference', 60)->nullable();
                $t->date('customer_reference_date')->nullable();
                $t->string('order_created_by', 60)->nullable();
                $t->string('mode', 30)->nullable();
                $t->integer('order_qty')->nullable();
                $t->date('latest_confirmation_date')->nullable();
                $t->date('latest_fund_date')->nullable();
                $t->string('plant', 20)->nullable();
                $t->string('segment', 60)->nullable();
                $t->integer('bill_qty')->nullable();
                $t->integer('balance_qty')->nullable();
                $t->date('latest_promise_date')->nullable();
                $t->date('order_date')->nullable();
                $t->string('sub_group', 100)->nullable();
                $t->string('batch', 30)->nullable();
                $t->string('som_order', 30)->nullable();
                $t->string('som_status', 30)->nullable();
                $t->string('cca', 20)->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index(['source', 'so_number'], 'xlr8_oem_live_orders_key_idx');
                $t->index('branch_code');
                $t->index('import_log_id');
            });
        }

        // Dealer-system retail invoices (Retail)
        if (! Schema::hasTable('xlr8_oem_retail_invoices')) {
            Schema::create('xlr8_oem_retail_invoices', function (Blueprint $t) {
                $t->id();
                $t->string('invoice_number', 30)->nullable();
                $t->dateTime('invoice_datetime')->nullable();
                $t->string('cancel_credit_note_no', 30)->nullable();
                $t->date('cancel_credit_note_date')->nullable();
                $t->dateTime('cancellation_datetime')->nullable();
                $t->dateTime('irn_generated_date')->nullable();
                $t->dateTime('irn_cancelled_date')->nullable();
                $t->decimal('invoice_amount', 15, 2)->nullable();
                $t->string('dealer_parent_code', 20)->nullable();
                $t->string('dealer_parent_name', 150)->nullable();
                $t->string('dealer_location_code', 20)->nullable();
                $t->string('dealer_location_name', 100)->nullable();
                $t->string('sc_code', 30)->nullable();
                $t->string('sc_name', 150)->nullable();
                $t->string('invoice_status', 30)->nullable();
                $t->date('delivery_note_date')->nullable();
                $t->string('delivery_note_number', 30)->nullable();
                $t->string('oem_invoice_number', 30)->nullable();
                $t->date('oem_invoice_date')->nullable();
                $t->string('oem_model_code', 30)->nullable();
                $t->string('chassis_number', 30)->nullable();
                $t->string('vin', 30)->nullable();
                $t->string('engine_number', 30)->nullable();
                $t->string('model_group', 100)->nullable();
                $t->string('model_description', 150)->nullable();
                $t->string('model_variant', 100)->nullable();
                $t->integer('seating')->nullable();
                $t->string('color', 60)->nullable();
                $t->string('demo_vehicle', 10)->nullable();
                $t->string('customer_type', 50)->nullable();
                $t->string('corporate_type', 50)->nullable();
                $t->string('corporate_name', 150)->nullable();
                $t->string('corporate_code', 30)->nullable();
                $t->string('corporate_scheme_name', 150)->nullable();
                $t->decimal('total_corporate_discount', 15, 2)->nullable();
                $t->string('customer_gstin', 20)->nullable();
                $t->string('customer_name', 150)->nullable();
                $t->string('customer_id', 30)->nullable();
                $t->string('customer_address', 500)->nullable();
                $t->string('customer_city', 100)->nullable();
                $t->string('customer_tehsil', 100)->nullable();
                $t->string('customer_district', 100)->nullable();
                $t->text('pan_number')->nullable();   // encrypted (DEC-216)
                $t->string('pan_number_hash', 64)->nullable()->index();
                $t->string('financier', 150)->nullable();
                $t->string('price_type', 30)->nullable();
                $t->decimal('selling_price', 15, 2)->nullable();
                $t->decimal('dealer_discount', 15, 2)->nullable();
                $t->decimal('oem_scheme_discount', 15, 2)->nullable();
                $t->decimal('cpc_csd_discount', 15, 2)->nullable();
                $t->decimal('corporate_discount_amount', 15, 2)->nullable();
                $t->decimal('tcs_amount', 15, 2)->nullable();
                $t->decimal('cess_rate', 7, 3)->nullable();
                $t->decimal('cess_amount', 15, 2)->nullable();
                $t->decimal('gst_rate', 7, 3)->nullable();
                $t->decimal('gst_amount', 15, 2)->nullable();
                $t->decimal('cgst_rate', 7, 3)->nullable();
                $t->decimal('cgst_amount', 15, 2)->nullable();
                $t->decimal('sgst_rate', 7, 3)->nullable();
                $t->decimal('sgst_amount', 15, 2)->nullable();
                $t->decimal('igst_rate', 7, 3)->nullable();
                $t->decimal('igst_amount', 15, 2)->nullable();
                $t->decimal('ugst_rate', 7, 3)->nullable();
                $t->decimal('ugst_amount', 15, 2)->nullable();
                $t->decimal('epc_amount', 15, 2)->nullable();
                $t->string('sale_type', 50)->nullable();
                $t->string('booking_number', 30)->nullable();
                $t->dateTime('booking_datetime')->nullable();
                $t->string('exchange_indicator', 20)->nullable();
                $t->string('exchange_reg_number', 30)->nullable();
                $t->string('exchange_scheme_name', 150)->nullable();
                $t->string('exchange_make', 100)->nullable();
                $t->string('exchange_model', 100)->nullable();
                $t->decimal('exchange_discount_amount', 15, 2)->nullable();
                $t->string('mitra_type', 50)->nullable();
                $t->string('mitra_id', 30)->nullable();
                $t->string('mitra_name', 150)->nullable();
                $t->string('dealer_code', 20)->nullable();
                $t->string('material_code', 30)->nullable();
                $t->string('phone', 20)->nullable();
                $t->text('aadhaar')->nullable();   // encrypted (DEC-216)
                $t->string('aadhaar_hash', 64)->nullable()->index();
                $t->string('pin', 10)->nullable();
                $t->decimal('fame_incentive', 15, 2)->nullable();
                $t->string('allotment_number', 30)->nullable();
                $t->dateTime('allotment_datetime')->nullable();
                $t->decimal('loyalty_discount_amount', 15, 2)->nullable();
                $t->string('evaluation_id', 30)->nullable();
                $t->date('evaluation_date')->nullable();
                $t->string('mile_id', 30)->nullable();
                $t->decimal('welcome_discount_amount', 15, 2)->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->string('location_code', 25)->nullable();
                $t->unsignedBigInteger('financier_id')->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index(['invoice_number'], 'xlr8_oem_retail_invoices_key_idx');
                $t->index('branch_code');
                $t->index('location_code');
                $t->index('chassis_number');
                $t->index('import_log_id');
            });
        }

        // OEM purchase invoices (Billing)
        if (! Schema::hasTable('xlr8_oem_purchase_invoices')) {
            Schema::create('xlr8_oem_purchase_invoices', function (Blueprint $t) {
                $t->id();
                $t->string('oem_invoice_no', 30)->nullable();
                $t->date('oem_invoice_date')->nullable();
                $t->string('dealer_code', 20)->nullable();
                $t->string('purchase_from', 100)->nullable();
                $t->string('party_code', 30)->nullable();
                $t->string('party_name', 150)->nullable();
                $t->string('plant_code', 20)->nullable();
                $t->string('plant_description', 100)->nullable();
                $t->string('model_group', 100)->nullable();
                $t->string('model_variant', 100)->nullable();
                $t->integer('seating')->nullable();
                $t->string('color', 60)->nullable();
                $t->string('oem_model_code', 30)->nullable();
                $t->string('model_description', 150)->nullable();
                $t->string('po_number', 30)->nullable();
                $t->string('so_number', 30)->nullable();
                $t->string('chassis_number', 30)->nullable();
                $t->string('engine_number', 30)->nullable();
                $t->string('demo_vehicle', 10)->nullable();
                $t->string('key_number', 20)->nullable();
                $t->string('vehicle_status', 30)->nullable();
                $t->string('logical_status', 30)->nullable();
                $t->string('grn_number', 30)->nullable();
                $t->dateTime('grn_datetime')->nullable();
                $t->dateTime('grn_received_date')->nullable();
                $t->decimal('net_dealer_price', 15, 2)->nullable();
                $t->decimal('freight_charge', 15, 2)->nullable();
                $t->decimal('cgst_amount', 15, 2)->nullable();
                $t->decimal('cgst_rate', 7, 3)->nullable();
                $t->decimal('igst_amount', 15, 2)->nullable();
                $t->decimal('igst_rate', 7, 3)->nullable();
                $t->decimal('sgst_amount', 15, 2)->nullable();
                $t->decimal('sgst_rate', 7, 3)->nullable();
                $t->decimal('cess_amount', 15, 2)->nullable();
                $t->decimal('cess_rate', 7, 3)->nullable();
                $t->decimal('igst28_amount', 15, 2)->nullable();
                $t->decimal('total_invoice_amount', 15, 2)->nullable();
                $t->string('sap_gst_invoice_id', 30)->nullable();
                $t->date('sap_gst_invoice_date')->nullable();
                $t->decimal('proposed_tds_amount', 15, 2)->nullable();
                $t->string('bill_type', 20)->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index(['oem_invoice_no'], 'xlr8_oem_purchase_invoices_key_idx');
                $t->index('branch_code');
                $t->index('chassis_number');
                $t->index('import_log_id');
            });
        }

        // OEM claims (Exchange / Corporate / Loyalty / ORC / Online GST / CSD)
        if (! Schema::hasTable('xlr8_oem_claims')) {
            Schema::create('xlr8_oem_claims', function (Blueprint $t) {
                $t->id();
                $t->string('source', 30);
                $t->string('dealer_code', 20)->nullable();
                $t->string('dealer_location', 100)->nullable();
                $t->string('claim_number', 30)->nullable();
                $t->date('claim_date')->nullable();
                $t->string('chassis_number', 30)->nullable();
                $t->string('relationship', 60)->nullable();
                $t->string('dealer_scheme', 150)->nullable();
                $t->decimal('dealer_share_amount', 15, 2)->nullable();
                $t->decimal('scheme_amount', 15, 2)->nullable();
                $t->decimal('oem_claim_amount', 15, 2)->nullable();
                $t->decimal('claim_amount', 15, 2)->nullable();
                $t->decimal('total_claim_amount', 15, 2)->nullable();
                $t->string('claim_status', 60)->nullable();
                $t->string('credit_note_number', 30)->nullable();
                $t->date('credit_note_date')->nullable();
                $t->decimal('credit_note_amount', 15, 2)->nullable();
                $t->string('manual_credit_note_number', 30)->nullable();
                $t->date('manual_credit_note_date')->nullable();
                $t->decimal('manual_credit_note_amount', 15, 2)->nullable();
                $t->string('debit_note_number', 30)->nullable();
                $t->date('debit_note_date')->nullable();
                $t->decimal('debit_note_amount', 15, 2)->nullable();
                $t->string('manual_debit_note_number', 30)->nullable();
                $t->date('manual_debit_note_date')->nullable();
                $t->decimal('manual_debit_note_amount', 15, 2)->nullable();
                $t->string('co_status', 60)->nullable();
                $t->string('zam_status', 60)->nullable();
                $t->string('claim_empowerment_id', 30)->nullable();
                $t->date('claim_empowerment_date')->nullable();
                $t->string('claim_empowerment_status', 60)->nullable();
                $t->string('trc_applicable', 30)->nullable();
                $t->string('trc_doc_id', 30)->nullable();
                $t->date('trc_doc_date')->nullable();
                $t->string('trc_doc_status', 60)->nullable();
                $t->string('deviation_id', 30)->nullable();
                $t->date('deviation_date')->nullable();
                $t->string('corporate_name', 150)->nullable();
                $t->string('corporate_category', 60)->nullable();
                $t->decimal('oem_share_amount', 15, 2)->nullable();
                $t->decimal('total_amount', 15, 2)->nullable();
                $t->decimal('total_corporate_claim_amount', 15, 2)->nullable();
                $t->string('ao_selected_scheme', 60)->nullable();
                $t->decimal('ao_approved_amount', 15, 2)->nullable();
                $t->date('ao_approved_date')->nullable();
                $t->string('ao_status', 60)->nullable();
                $t->string('ao_remarks', 500)->nullable();
                $t->string('zo_status', 60)->nullable();
                $t->string('zo_remarks', 500)->nullable();
                $t->string('claim_remarks', 500)->nullable();
                $t->string('sskm_status', 60)->nullable();
                $t->string('sskm_remarks', 500)->nullable();
                $t->string('old_vehicle_reg_no', 30)->nullable();
                $t->string('mm_invoice_number', 30)->nullable();
                $t->date('mm_invoice_date')->nullable();
                $t->decimal('orc_claim_amount', 15, 2)->nullable();
                $t->decimal('cgst_rate', 7, 3)->nullable();
                $t->decimal('cgst_amount', 15, 2)->nullable();
                $t->decimal('sgst_rate', 7, 3)->nullable();
                $t->decimal('sgst_amount', 15, 2)->nullable();
                $t->decimal('igst_rate', 7, 3)->nullable();
                $t->decimal('igst_amount', 15, 2)->nullable();
                $t->decimal('total_tax_amount', 15, 2)->nullable();
                $t->decimal('tds_amount', 15, 2)->nullable();
                $t->string('regional_office', 100)->nullable();
                $t->string('claim_type', 60)->nullable();
                $t->string('model_group', 100)->nullable();
                $t->string('fin_year', 10)->nullable();
                $t->string('scheme_month', 20)->nullable();
                $t->string('scheme_number', 60)->nullable();
                $t->decimal('amount_per_vehicle', 15, 2)->nullable();
                $t->decimal('approved_claim_amount', 15, 2)->nullable();
                $t->string('dealer_remarks', 500)->nullable();
                $t->string('co_remarks', 500)->nullable();
                $t->date('co_approved_date')->nullable();
                $t->string('zam_remarks', 500)->nullable();
                $t->date('zam_approved_date')->nullable();
                $t->string('irn_status', 60)->nullable();
                $t->string('digital_signature_status', 60)->nullable();
                $t->string('proposal_id', 60)->nullable();
                $t->string('dms_credit_note_number', 30)->nullable();
                $t->date('dms_credit_note_date')->nullable();
                $t->decimal('dms_credit_note_amount', 15, 2)->nullable();
                $t->string('parent_code', 20)->nullable();
                $t->decimal('csd_cpc_discount_amount', 15, 2)->nullable();
                $t->decimal('dealer_amount', 15, 2)->nullable();
                $t->decimal('co_approved_amount', 15, 2)->nullable();
                $t->string('co_approver_id', 60)->nullable();
                $t->decimal('zam_approved_amount', 15, 2)->nullable();
                $t->string('zam_approver_id', 60)->nullable();
                $t->string('rejected_debit_note_number', 30)->nullable();
                $t->date('rejected_debit_note_date')->nullable();
                $t->decimal('rejected_debit_note_amount', 15, 2)->nullable();
                $t->date('manual_rejected_date')->nullable();
                $t->string('manual_claim_status', 60)->nullable();
                $t->string('branch_code', 25)->nullable();
                $t->string('dealer_channel', 20)->nullable();
                $t->unsignedBigInteger('import_log_id')->nullable();
                $t->unsignedInteger('source_row')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->softDeletes();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->index(['source', 'claim_number'], 'xlr8_oem_claims_key_idx');
                $t->index('branch_code');
                $t->index('chassis_number');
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
