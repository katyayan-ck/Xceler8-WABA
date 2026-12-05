<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-161 (owner 14-10-2026, clean-up C1): drop the leftover tables that no model and no code use.
 *
 * - With rows, approved by the owner: the old booking RTO value table, the DEC-104 permission backup and two Spares
 *   tables (billed RO, transit) — copied first to `backups/dec161-before-cleanup-2026-10-14.sql` on the local copy; take
 *   the usual pre-deploy backup on a server.
 * - Expected empty (their models were removed with DEC-161): dropped only when they really are empty, otherwise left
 *   in place and logged, so no data is lost on an environment that differs.
 *
 * `down()` recreates the structures (empty); the rows come back from the backup.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const WITH_ROWS = [
        'xlr8_booking_rto_value',
        'xlr8_iam_permission_backup_dec104',
        'xlr8_spare_billedro',
        'xlr8_spare_transit',
    ];

    /** @var list<string> */
    private const EXPECTED_EMPTY = [
        'xlr8_booking_fee_collection',
        'garages',
        'xlr8_vehicle_pricing_affected',
        'xlr8_vehicle_pricing_csd',
        'xlr8_vehicle_pricing_draft',
        'xlr8_booking_accessories',
    ];

    /** @var array<string, string> the structure of each table on 14-10-2026 */
    private const DDL = [
        'xlr8_booking_rto_value' => <<<'SQL'
CREATE TABLE `xlr8_booking_rto_value` (
  `id` int NOT NULL AUTO_INCREMENT,
  `vehicle_id` int NOT NULL,
  `permit` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `inv` int NOT NULL,
  `rto_tax` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tax_amount` int NOT NULL,
  `rto_surcharge` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `surcharge_amount` int NOT NULL,
  `rto_tax_rebate` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tax_rebate_amount` int NOT NULL,
  `rto_greentax` int NOT NULL,
  `rto_hpn` int NOT NULL,
  `rto_fitness` int NOT NULL,
  `rto_regn_fee` int NOT NULL,
  `rto_tcc` int NOT NULL,
  `rto_service_charge` int NOT NULL,
  `rto_sc_applicable` int NOT NULL DEFAULT '0',
  `net_rto_amount` int NOT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL,
        'xlr8_iam_permission_backup_dec104' => <<<'SQL'
CREATE TABLE `xlr8_iam_permission_backup_dec104` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `permission_id` bigint unsigned NOT NULL,
  `row` json NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        'xlr8_spare_billedro' => <<<'SQL'
CREATE TABLE `xlr8_spare_billedro` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ro_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `bill_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `bill_type` int NOT NULL,
  `bill_date` date NOT NULL,
  `rgn_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `bill_status` int NOT NULL,
  `part_id` int NOT NULL,
  `qty` int NOT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL,
        'xlr8_spare_transit' => <<<'SQL'
CREATE TABLE `xlr8_spare_transit` (
  `id` int NOT NULL AUTO_INCREMENT,
  `invoice_no` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `part_id` int NOT NULL,
  `quantity` int NOT NULL,
  `price` decimal(11,2) NOT NULL,
  `tax` decimal(11,2) DEFAULT NULL,
  `lr_date` date DEFAULT NULL,
  `store_id` int NOT NULL,
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL,
        'xlr8_booking_fee_collection' => <<<'SQL'
CREATE TABLE `xlr8_booking_fee_collection` (
  `id` int NOT NULL AUTO_INCREMENT,
  `customer_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `care_of` int DEFAULT NULL,
  `care_of_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `mobile_no` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `model` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `otf_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `chassis_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `branch` int DEFAULT NULL,
  `location` int DEFAULT NULL,
  `category_id` int DEFAULT NULL,
  `inv_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `inv_date` date DEFAULT NULL,
  `permit_id` int DEFAULT NULL,
  `agent_id` int DEFAULT NULL,
  `agent_location` int DEFAULT NULL,
  `mode` int DEFAULT NULL,
  `amount` decimal(15,2) DEFAULT NULL,
  `data_status` int NOT NULL DEFAULT '1',
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `chassis_no_unique` (`chassis_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL,
        'garages' => <<<'SQL'
CREATE TABLE `garages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `person_id` bigint unsigned DEFAULT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `state` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pincode` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL,
  `contact_person` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `garages_is_active_index` (`is_active`),
  KEY `idx_garages_person` (`person_id`),
  KEY `idx_garages_active` (`is_active`),
  KEY `idx_garages_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        'xlr8_vehicle_pricing_affected' => <<<'SQL'
CREATE TABLE `xlr8_vehicle_pricing_affected` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_session_id` bigint unsigned NOT NULL,
  `model_code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `variant_code` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `error_message` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_aff_session_model` (`import_session_id`,`model_code`,`variant_code`),
  KEY `idx_aff_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        'xlr8_vehicle_pricing_csd' => <<<'SQL'
CREATE TABLE `xlr8_vehicle_pricing_csd` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `model_code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `wef_date` date NOT NULL,
  `expired_on` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `ex_showroom_price` decimal(14,2) NOT NULL DEFAULT '0.00',
  `extra_json` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_csd_model_wef` (`model_code`,`wef_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        'xlr8_vehicle_pricing_draft' => <<<'SQL'
CREATE TABLE `xlr8_vehicle_pricing_draft` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `model_code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `permit` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Private',
  `vin_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'current',
  `channel` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal',
  `payload` json NOT NULL,
  `ex_showroom` decimal(14,2) DEFAULT NULL,
  `on_road_price` decimal(14,2) DEFAULT NULL,
  `import_session_id` bigint unsigned DEFAULT NULL,
  `generated_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_draft_key` (`model_code`,`permit`,`vin_type`,`channel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        'xlr8_booking_accessories' => <<<'SQL'
CREATE TABLE `xlr8_booking_accessories` (
  `id` int NOT NULL AUTO_INCREMENT,
  `segment` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `model` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `variant` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'ANY',
  `item` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `part_no` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `price` int NOT NULL,
  `details` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `bundle` tinyint(1) NOT NULL DEFAULT '0',
  `status` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL,
    ];

    public function up(): void
    {
        foreach (self::WITH_ROWS as $table) {
            Schema::dropIfExists($table);
        }
        foreach (self::EXPECTED_EMPTY as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $rows = DB::table($table)->count();
            if ($rows > 0) {
                Log::warning('DEC-161: table kept because it is not empty', ['table' => $table, 'rows' => $rows]);

                continue;
            }
            Schema::drop($table);
        }
    }

    public function down(): void
    {
        foreach (self::DDL as $table => $sql) {
            if (! Schema::hasTable($table)) {
                DB::statement($sql);
            }
        }
    }
};
