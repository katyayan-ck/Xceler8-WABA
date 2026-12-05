<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-300 (owner 21-11): Service → Concern. `xlr8_oem_svc_concerns` gains the four Concerns-sheet columns the list shows
 * (Vehicle User Name, Repair Order: Service Type / Invoice No / Invoice Date), the typed fallbacks of the fetched columns
 * and the columns the form fills; staff are stored as name + employee code. `xlr8_oem_svc_ro_open` gains the Service
 * Advisor's employee code (the concern's `repair_order` is indexed since DEC-294).
 */
return new class extends Migration
{
    /** table => [column => [type, length?]] */
    private const ADD = [
        'xlr8_oem_svc_concerns' => [
            // imported (Concerns sheet)
            'vehicle_user_name' => ['string', 255], 'ro_service_type' => ['string', 60], 'ro_invoice_no' => ['string', 255],
            'ro_invoice_date' => ['dateTime'],
            // typed fallbacks of the fetched columns (shown only while the import has no value)
            'customer_name_manual' => ['string', 150], 'service_type_manual' => ['string', 60], 'bill_no_manual' => ['string', 100],
            'bill_date_manual' => ['date'], 'sa_name' => ['string', 150], 'sa_code' => ['string', 30],
            'opening_no_response_manual' => ['string', 10], 'closing_no_response_manual' => ['string', 10],
            // the form
            'mobile' => ['string', 20], 'service_category' => ['string', 100],
            'cxm_name' => ['string', 150], 'cxm_code' => ['string', 30], 'sm_name' => ['string', 150], 'sm_code' => ['string', 30],
            'dgm_name' => ['string', 150], 'dgm_code' => ['string', 30], 'gm_name' => ['string', 150], 'gm_code' => ['string', 30],
            'cre_name' => ['string', 150], 'cre_code' => ['string', 30], 'cxh_name' => ['string', 150], 'cxh_code' => ['string', 30],
            'category_by_cxh' => ['string', 255], 'sub_category_by_cxh' => ['string', 255], 'concern_description_by_cxh' => ['text'],
            'dealer_cause' => ['text'], 'action_taken' => ['text'], 'learnings' => ['text'], 'dealer_status_code' => ['string', 150],
            'psf_remarks' => ['text'], 'additional_remarks' => ['text'],
        ],
        'xlr8_oem_svc_ro_open' => [
            'service_advisor_code' => ['string', 30],
        ],
    ];

    public function up(): void
    {
        foreach (self::ADD as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table, $columns) {
                foreach ($columns as $column => $spec) {
                    if (Schema::hasColumn($table, $column)) {
                        continue;
                    }
                    $spec[0] === 'string' ? $t->string($column, $spec[1])->nullable() : $t->{$spec[0]}($column)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::ADD as $table => $columns) {
            $existing = array_values(array_filter(array_keys($columns), fn (string $c) => Schema::hasTable($table) && Schema::hasColumn($table, $c)));
            if ($existing !== []) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($existing));
            }
        }
    }
};
