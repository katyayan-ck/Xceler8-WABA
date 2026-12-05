<?php

/*
| Database backups (DEC-191, owner 19-10) — App\Services\System\BackupService.
| Tiers: 6h (every 6 hours), weekly, fortnightly, monthly — scheduled in routes/console.php; manual / pre-restore /
| pre-reset are taken on demand. Retention (owner): 6h kept until the latest weekly, weekly until the latest fortnightly,
| fortnightly until the latest monthly, monthly the last `backup.monthly_keep` (setting, default 12).
*/

return [
    // folder holding mysqldump / mysql (Laragon: …\bin\mysql\mysql-8.x\bin); empty = found on the PATH
    'mysql_bin_dir' => env('MYSQL_BIN_DIR', ''),

    // outside the web folder; never committed (storage/app is git-ignored)
    'path' => storage_path('app/private/backups'),

    // on-demand backups (manual, pre-restore, pre-reset, reference) kept per kind
    'keep_on_demand' => 10,

    /*
    | Reference copy (DEC-218, owner 24-10 U-5): `php artisan backup:reference` dumps only these tables — masters,
    | pricing, users and their people records, roles and permissions — so they can be loaded into another server
    | (stage / UAT) without touching its enquiries, quotations, bookings, receipts or logs. A name ending in `*` is a
    | prefix. Both servers must run the same code version (same migrations). Runbook FRS 37 §2.1.
    */
    'reference_tables' => [
        // organisation masters
        'xlr8_admin_branch', 'xlr8_admin_department', 'xlr8_admin_desig_dept_tree', 'xlr8_admin_designation',
        'xlr8_admin_division', 'xlr8_admin_location', 'xlr8_admin_vertical',
        // vehicle masters and content
        'xlr8_vehicle_accessories', 'xlr8_vehicle_accessory_scopes', 'xlr8_vehicle_color', 'xlr8_vehicle_feature_item',
        'xlr8_vehicle_model', 'xlr8_vehicle_model_spec', 'xlr8_vehicle_segment', 'xlr8_vehicle_spec_item',
        'xlr8_vehicle_subsegment', 'xlr8_vehicle_trim', 'xlr8_vehicle_trim_feature', 'xlr8_vehicle_variant',
        // lookups and other masters
        'xlr8_utils_keyword_master', 'xlr8_utils_keyvalue', 'xlr8_utils_synonyms', 'xlr8_utils_label_overrides',
        'xlr8_utils_enum_columns', 'xlr8_booking_dsa_master', 'xlr8_booking_financier', 'xlr8_booking_insurer',
        'xlr8_booking_rto_rule', 'xlr8_crm_lead_sources', 'xlr8_approval_topic', 'xlr8_approval_rule',
        'xlr8_approval_rule_level', 'xlr8_iam_user_type',
        // pricing (every pricing table: rules, prices, snapshots, history, sessions)
        'xlr8_vehicle_pricing*', 'xlr8_pricing_master_imports',
        // users and their people records
        'users', 'xlr8_admin_person', 'xlr8_admin_person_addresses', 'xlr8_admin_person_banking_details',
        'xlr8_admin_person_contacts', 'xlr8_admin_person_user_types', 'xlr8_admin_employee', 'xlr8_admin_employee_history',
        'xlr8_admin_user_reporting', 'xlr8_admin_user_scopes', 'xlr8_iam_password_history',
        // roles (designations above) and permissions
        'xlr8_iam_module', 'xlr8_iam_process', 'xlr8_iam_permissions', 'xlr8_iam_role_has_permissions',
        'xlr8_iam_model_has_roles', 'xlr8_iam_model_has_permissions', 'xlr8_iam_user_permission_denials',
        'xlr8_iam_access_rule',
    ],
];
