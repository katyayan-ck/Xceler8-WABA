<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-298 (owner 20-11): the Concern Data tables follow the owner's header lists — imported (yellow) columns, each
 * repeating one with its keyword code beside it, and the columns the Sales → Concern screens fill (orange). Columns the
 * import no longer reads are dropped (the tables were emptied for the clean start, DEC-297; created by DEC-296).
 */
return new class extends Migration
{
    /** table => [columns to drop] */
    private const DROP = [
        'xlr8_oem_sls_pre_concerns' => ['dealer_closed_date', 'crm_closed_date', 'dealer_status', 'ccrm_status', 'dealer_remarks'],
        'xlr8_oem_sls_post_concerns' => ['dealer_status', 'dealer_closed_date', 'ccrm_status', 'concern_description'],
    ];

    /** table => [column => [type, length?]] — import codes and screen fields */
    private const ADD = [
        'xlr8_oem_sls_pre_concerns' => [
            'concern_status_code' => ['string', 150], 'category_code' => ['string', 150], 'sub_category_code' => ['string', 150],
            'concern_detail_code' => ['string', 150], 'cause_code' => ['string', 150],
            'cccf_time' => ['time'], 'reopen_time' => ['time'], 'l1lc_date' => ['date'], 'l1lc_time' => ['time'],
            'l1lc_tat_hours' => ['decimal'], 'concern_type_code' => ['string', 150], 'dealer_category_code' => ['string', 150],
            'dealer_sub_category_code' => ['string', 150], 'dealer_concern_detail_code' => ['string', 150], 'root_cause' => ['text'],
            'dealer_status_code' => ['string', 150], 'dealer_branch_code' => ['string', 25], 'dealer_location_code' => ['string', 25],
            'sc_code' => ['string', 30], 'sm_code' => ['string', 30],
        ],
        'xlr8_oem_sls_post_concerns' => [
            'sa_sc_name' => ['string', 150], 'sa_sc_code' => ['string', 30],
            'cccf_source_code' => ['string', 150], 'reopened_code' => ['string', 150], 'followup_mode_code' => ['string', 150],
            'doc_status_code' => ['string', 150], 'concern_status_code' => ['string', 150], 'binning_category_code' => ['string', 150],
            'binning_attributes_code' => ['string', 150], 'secondary_root_cause_code' => ['string', 150],
            'cccf_time' => ['time'], 'reopen_date' => ['date'], 'reopen_time' => ['time'], 'mobile' => ['string', 20],
            'concern_type_code' => ['string', 150], 'dealer_category_code' => ['string', 150], 'dealer_sub_category_code' => ['string', 150],
            'dealer_concern_detail_code' => ['string', 150], 'dealer_status_code' => ['string', 150],
        ],
        'xlr8_oem_sls_itc_interactions' => [
            'interaction_status_code' => ['string', 150], 'interaction_purpose_code' => ['string', 150],
            'root_cause' => ['text'], 'action_taken' => ['text'], 'dealer_status_code' => ['string', 150],
        ],
    ];

    public function up(): void
    {
        foreach (self::DROP as $table => $columns) {
            $existing = array_values(array_filter($columns, fn (string $c) => Schema::hasTable($table) && Schema::hasColumn($table, $c)));
            if ($existing !== []) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($existing));
            }
        }
        foreach (self::ADD as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table, $columns) {
                foreach ($columns as $column => $spec) {
                    if (Schema::hasColumn($table, $column)) {
                        continue;
                    }
                    match ($spec[0]) {
                        'string' => $t->string($column, $spec[1])->nullable(),
                        'decimal' => $t->decimal($column, 10, 2)->nullable(),
                        default => $t->{$spec[0]}($column)->nullable(),
                    };
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::ADD as $table => $columns) {
            // none of these columns existed before this migration
            $existing = array_values(array_filter(array_keys($columns), fn (string $c) => Schema::hasTable($table) && Schema::hasColumn($table, $c)));
            if ($existing !== []) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($existing));
            }
        }
        $restore = [
            'xlr8_oem_sls_pre_concerns' => ['dealer_closed_date' => 'date', 'crm_closed_date' => 'date', 'dealer_status' => 30, 'ccrm_status' => 30, 'dealer_remarks' => 'text'],
            'xlr8_oem_sls_post_concerns' => ['dealer_status' => 30, 'dealer_closed_date' => 'date', 'ccrm_status' => 30, 'concern_description' => 'text'],
        ];
        foreach ($restore as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table, $columns) {
                foreach ($columns as $column => $type) {
                    if (! Schema::hasColumn($table, $column)) {
                        is_int($type) ? $t->string($column, $type)->nullable() : $t->{$type}($column)->nullable();
                    }
                }
            });
        }
    }
};
