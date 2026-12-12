<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-364 (owner 08-12): the Service Claim Data workbook (28-11 Sarathi file) — one table per sheet with its highlighted
 * columns (plus Location Code and the FSC report's Repair Order Number), the OEM bookkeeping columns and the six audit
 * columns: Claimed Unclaimed Report, Warranty Claim Detailed Report, FSC Claim Status Report, Claim Status Report and
 * the Index claim rules. down() drops the five tables (created here; nothing else writes them).
 */
return new class extends Migration
{
    /**
     * Table => [column => type, …], `index` = indexed columns. Types: `s:N` string(N), `m` money decimal(15,2), `q`
     * quantity decimal(15,3), `r` percent decimal(7,3), `i` integer, `d` date.
     */
    private const TABLES = [
        'xlr8_oem_svc_claim_lines' => [
            'columns' => [
                'dealer_location' => 's:100', 'dealer_location_code' => 's:20', 'ro_date' => 'd', 'ro_number' => 's:30',
                'ro_closed_date' => 'd', 'ro_bill_date' => 'd', 'service_category' => 's:60', 'service_type' => 's:60',
                'registration_number' => 's:30', 'chassis_number' => 's:30', 'sales_segment_code' => 's:30', 'vehicle_name' => 's:100',
                'customer_name' => 's:150', 'customer_type' => 's:30', 'service_advisor' => 's:100', 'odometer_reading' => 'i',
                'ro_status' => 's:30', 'part_or_labour' => 's:20', 'product_name' => 's:150', 'product_code' => 's:40',
                'quantity' => 'q', 'billable_type' => 's:30', 'verbatim_name' => 's:100', 'service_action_attended' => 's:10',
                'claim_indicator' => 's:10', 'part_labour_amount' => 'm', 'claim_amount' => 'm', 'claim_status' => 's:60',
                'claim_name' => 's:40',
            ],
            'index' => ['ro_number', 'product_code', 'ro_date', 'claim_name'],
        ],
        'xlr8_oem_svc_warranty_claims' => [
            'columns' => [
                'dealer_code' => 's:20', 'dealer_location_code' => 's:20', 'dealer_location' => 's:100', 'ro_number' => 's:30',
                'invoice_number' => 's:30', 'claim_date' => 'd', 'preapproval_request_number' => 's:30', 'preapproval_number' => 's:40',
                'ack_number' => 's:30', 'ack_date' => 'd', 'status' => 's:40', 'claim_type' => 's:40', 'claim_sub_type' => 's:40',
                'part_labour_code' => 's:40', 'part_description' => 's:150', 'quantity' => 'q', 'rate' => 'm',
                'part_tax_amount' => 'm', 'part_sgst_amount' => 'm', 'part_cgst_amount' => 'm', 'part_igst_amount' => 'm',
                'part_amount' => 'm', 'labour_amount' => 'm', 'standard_hours' => 'q', 'labour_assessable_value' => 'm',
                'labour_cgst_amount' => 'm', 'labour_sgst_amount' => 'm', 'labour_igst_amount' => 'm', 'tax_amount' => 'm',
                'total_amount' => 'm', 'rejection_reason' => 's:255', 'credit_note_amount' => 'm', 'credit_note_number' => 's:30',
                'credit_note_date' => 'd', 'debit_note_amount' => 'm', 'debit_note_number' => 's:30', 'debit_note_date' => 'd',
            ],
            'index' => ['invoice_number', 'part_labour_code', 'ro_number', 'claim_date'],
        ],
        'xlr8_oem_svc_fsc_claims' => [
            'columns' => [
                'claim_number' => 's:30', 'status' => 's:40', 'claim_amount' => 'm', 'dealer_location_code' => 's:20',
                'claim_date' => 'd', 'ro_number' => 's:30', 'ro_intake_date' => 'd', 'ro_closed_date' => 'd', 'sgst_rate' => 'r',
                'sgst_amount' => 'm', 'cgst_rate' => 'r', 'cgst_amount' => 'm', 'igst_rate' => 'r', 'igst_amount' => 'm',
                'tax_amount' => 'm', 'credit_note_number' => 's:30', 'credit_note_date' => 'd', 'credited_amount' => 'm',
                'debit_note_number' => 's:30', 'debit_date' => 'd', 'debited_amount' => 'm', 'mfg_ack_date' => 'd', 'party_type' => 's:100',
            ],
            'index' => ['ro_number', 'claim_number', 'claim_date'],
        ],
        'xlr8_oem_svc_claim_statuses' => [
            'columns' => [
                'claim_number' => 's:30', 'claim_status' => 's:60', 'claim_amount' => 'm', 'dealer_location_code' => 's:20',
                'record_type' => 's:60', 'claim_type' => 's:60', 'rejection_reason' => 's:255', 'rejection_description' => 's:255',
                'rejection_code' => 's:60', 'ro_number' => 's:30', 'mfg_ack_number' => 's:30', 'tds_amount' => 'm',
                'approval_amount' => 'm', 'total_without_tax' => 'm',
            ],
            'index' => ['claim_number', 'ro_number'],
        ],
        'xlr8_oem_svc_claim_rules' => [
            'columns' => [
                'service_category' => 's:60', 'billable_type' => 's:60', 'claim_type' => 's:60', 'model' => 's:60',
                'sb_combination' => 's:10', 'sbc_combination' => 's:10', 'warranty_part' => 's:10', 'warranty_labour' => 's:10',
                'pdi_labour' => 's:10', 'fs_labour' => 's:10', 'fs_consumable_part' => 's:10', 'fs_consumable_labour' => 's:10',
                'sd_part' => 's:10', 'sd_labour' => 's:10', 'amc_part' => 's:10', 'amc_labour' => 's:10', 'ao_capitalize' => 's:10',
                'compensation' => 's:10',
            ],
            'index' => ['service_category'],
        ],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $spec) {
            if (Schema::hasTable($table)) {
                continue;
            }
            Schema::create($table, function (Blueprint $t) use ($spec) {
                $t->id();
                foreach ($spec['columns'] as $column => $type) {
                    match (true) {
                        str_starts_with($type, 's:') => $t->string($column, (int) substr($type, 2))->nullable(),
                        $type === 'm' => $t->decimal($column, 15, 2)->nullable(),
                        $type === 'q' => $t->decimal($column, 15, 3)->nullable(),
                        $type === 'r' => $t->decimal($column, 7, 3)->nullable(),
                        $type === 'i' => $t->integer($column)->nullable(),
                        default => $t->date($column)->nullable(),
                    };
                }
                $this->bookkeeping($t);
                foreach ($spec['index'] as $column) {
                    $t->index($column);
                }
            });
        }
    }

    public function down(): void
    {
        // created by this migration (DEC-364) — nothing else writes them
        foreach (array_reverse(array_keys(self::TABLES)) as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** The OEM bookkeeping columns (branch / location, import log, source row) and the six audit columns. */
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
        $t->index('import_log_id');
        $t->index(['branch_code', 'location_code']);
    }
};
