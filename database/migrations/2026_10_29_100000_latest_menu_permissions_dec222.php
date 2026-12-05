<?php

use App\Models\User;
use App\Services\IAM\DesignationPermissionMapService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-222 (owner 28-10 / 29-10, `latest_permissions.xlsx`): the latest menu permissions.
 * - the IAM modules ADM / IMP and the menu processes (process codes are unique project-wide: `ADM_RBAC`, `SLS_EXCH` carry
 *   their module prefix and are written without it — PermissionCode::PREFIXED);
 * - the sheet's menu codes, folded into `{module}.{process}.{activity}` (DEC-104), each granted to the superadmin;
 * - the old menu-level codes removed with their designation / user grants and denials;
 * - every designation set to `config/designation_permissions.php` (strictly the sheet) through
 *   `DesignationPermissionMapService::apply()` (also clears per-user grants / denials, DEC-218).
 * What is removed or replaced is saved first to `storage/app/private/migration-backups/dec222-{database}.json`; down()
 * deletes the new rows and puts the saved ones back.
 */
return new class extends Migration
{
    /** module code => name */
    private const MODULES = [
        'ADM' => 'Admin menus',
        'IMP' => 'Imports menus',
    ];

    /** [module, process code, name] */
    private const PROCESSES = [
        ['ADM', 'FNDN', 'Foundation menu'],
        ['ADM', 'PRC', 'Pricing menu'],
        ['ADM', 'ADM_RBAC', 'RBAC menu'],
        ['ADM', 'USR', 'Users menu'],
        ['ADM', 'UTL', 'Utilities menu'],
        ['ADM', 'VEH', 'Vehicles menu'],
        ['IMP', 'ADMIN', 'Admin imports'],
        ['IMP', 'SALES', 'Sales imports'],
        ['IMP', 'SERVICE', 'Service imports'],
        ['IMP', 'SPARES', 'Spares imports'],
        ['ACC', 'MGR', 'Accounts manager'],
        ['SLS', 'CRM', 'CRM sales'],
        ['SLS', 'SLS_EXCH', 'Exchange'],
        ['SLS', 'FIN', 'Sales finance'],
        ['SLS', 'TRXN', 'Transactions'],
        ['SLS', 'RFND', 'Refunds'],
    ];

    /** permission => [module, process, description] */
    private const PERMISSIONS = [
        'acc.cshr.sls_vw' => ['ACC', 'CSHR', 'Menu: Accounts › Cashier › Sales: Issue Receipt, SDR (hidden for now), RCR (hidden for now) — opens these screens (DEC-222).'],
        'acc.cshr.svc_vw' => ['ACC', 'CSHR', 'Menu: Accounts › Cashier › Service: Issue Receipt — opens these screens (DEC-222).'],
        'acc.exec.vw' => ['ACC', 'EXEC', 'Menu: Accounts › Executive: Cash Deposit Entry (hidden for now) — opens these screens (DEC-222).'],
        'acc.mgr.jv_vw' => ['ACC', 'MGR', 'Menu: Accounts › Manager: Journal Voucher — opens these screens (DEC-222).'],
        'acc.mgr.rcpt_vw' => ['ACC', 'MGR', 'Menu: Accounts › Manager: Issue Receipt — opens these screens (DEC-222).'],
        'acc.mgr.vw' => ['ACC', 'MGR', 'Menu: Accounts › Manager: Cash Collection Reconciliation (hidden for now), Cash Deposit Approval (hidden for now), SDR (hidden for now), RCR (hidden for now) — opens these screens (DEC-222).'],
        'adm.fndn.vw' => ['ADM', 'FNDN', 'Menu: Admin › Foundation: Branch, Location, Department, Division, Designation, Vertical — opens these screens (DEC-222).'],
        'adm.prc.vw' => ['ADM', 'PRC', 'Menu: Admin › Pricing: Pricing Process, Price Lookup, Dealer Charges, Discounting Breakup, RSA, Shield, Corporate, Exchange, Loyalty, RTO Rules, Insurance Rules, Insurance Companies, Insurance Preferences, Insurance Add-ons, Accessories, Accessory Scopes, Recalculation Log — opens these screens (DEC-222).'],
        'adm.rbac.vw' => ['ADM', 'ADM_RBAC', 'Menu: Admin › RBAC: Modules, Process, Permission — opens these screens (DEC-222).'],
        'adm.usr.vw' => ['ADM', 'USR', 'Menu: Admin › Users Info: User Type, Person, User, Employee — opens these screens (DEC-222).'],
        'adm.utl.vw' => ['ADM', 'UTL', 'Menu: Admin › Utilities: Message templates, Settings, Keyword Master, Key Values, Synonyms, Workbook headers, Form labels, Audit log — opens these screens (DEC-222).'],
        'adm.veh.vw' => ['ADM', 'VEH', 'Menu: Admin › Vehicles Info: Segment, Sub Segment, Vehicle Model, Variant, Vehicle Content, Compare Vehicles — opens these screens (DEC-222).'],
        'imp.admin.vw' => ['IMP', 'ADMIN', 'Menu: Imports › Import Operations: Admin — opens these screens (DEC-222).'],
        'imp.sales.vw' => ['IMP', 'SALES', 'Menu: Imports › Import Operations: Sales — opens these screens (DEC-222).'],
        'imp.service.vw' => ['IMP', 'SERVICE', 'Menu: Imports › Import Operations: Service — opens these screens (DEC-222).'],
        'imp.spares.vw' => ['IMP', 'SPARES', 'Menu: Imports › Import Operations: Spares — opens these screens (DEC-222).'],
        'prc.gen.prcl_vw' => ['PRC', 'PRC_GEN', 'Menu: Price List: All price lists, Passenger Vehicles, Taxi, Commercial Vehicles, Electric, LMM, LMM TZU, CSD — opens these screens (DEC-222).'],
        'sls.bkng.pend_vw' => ['SLS', 'BKNG', 'Menu: Sales › Booking › Pending: Pending DMS Data, Pending in Xceler8, Pending in DMS — opens these screens (DEC-222).'],
        'sls.bkng.vw' => ['SLS', 'BKNG', 'Menu: Sales › Booking: Xceler8 Booking List, Pending Payment Bookings, Nil Payment Bookings, Dummy Bookings, Erroneous Entries — opens these screens (DEC-222).'],
        'sls.clam.vw' => ['SLS', 'CLAM', 'Menu: Sales › Claims: Exchange (hidden for now), Welcome (hidden for now), Loyalty (hidden for now), CSD (hidden for now), Corporate (hidden for now), Oem Retail Support (hidden for now), Oem Liquidation Support (hidden for now), Erroneous Entries — opens these screens (DEC-222).'],
        'sls.crm.alrt_vw' => ['SLS', 'CRM', 'Menu: Sales › CRM Sales › Alerts: Fup Comments Mismatch (hidden for now), Fup Date Mismatch (hidden for now), Wrongfully Lost Enquiries (hidden for now), Fake Test Drive (hidden for now), Purchase Type Mismatch (Exchange) (hidden for now) — opens these screens (DEC-222).'],
        'sls.crm.cncn_int_vw' => ['SLS', 'CRM', 'Menu: Sales › CRM Sales › Concerns › Internal: Enquiry (hidden for now), Test Drive (hidden for now), Live Bookings (hidden for now), Cancelled Bookings (hidden for now), Delivered Vehicles (hidden for now) — opens these screens (DEC-222).'],
        'sls.crm.cncn_itlo_vw' => ['SLS', 'CRM', 'Menu: Sales › CRM Sales › Concerns › Intello: Enquiry (hidden for now), Test Drive (hidden for now), Live Bookings (hidden for now), Cancelled Bookings (hidden for now), Delivered Vehicles (hidden for now) — opens these screens (DEC-222).'],
        'sls.crm.cncn_vw' => ['SLS', 'CRM', 'Menu: Sales › CRM Sales › Concerns: Escalated (hidden for now) — opens these screens (DEC-222).'],
        'sls.crm.fdbk_vw' => ['SLS', 'CRM', 'Menu: Sales › CRM Sales › Feedback: New Enquiry, New Test Drive, New Booking, Cancelled Booking, New Vehicle Delivery — opens these screens (DEC-222).'],
        'sls.crm.outs_vw' => ['SLS', 'CRM', 'Menu: Sales › CRM Sales › Outstanding Management: Bookings (hidden for now), Delivered Vehicles (hidden for now) — opens these screens (DEC-222).'],
        'sls.crm.vrfn_vw' => ['SLS', 'CRM', 'Menu: Sales › CRM Sales › Verifications: Lost Enquiries, Receipt Confirmation (hidden for now) — opens these screens (DEC-222).'],
        'sls.crm.vw' => ['SLS', 'CRM', 'Menu: Sales › CRM Sales: Activations — opens these screens (DEC-222).'],
        'sls.enqr.assigned_long_vw' => ['SLS', 'ENQR', 'Menu: Sales › Enquiries: Assigned Long Enquiries — opens these screens (DEC-222).'],
        'sls.enqr.assigned_quick_vw' => ['SLS', 'ENQR', 'Menu: Sales › Enquiries: Assigned Quick Enquiries — opens these screens (DEC-222).'],
        'sls.enqr.hyperlocal_vw' => ['SLS', 'ENQR', 'Menu: Sales › Enquiries: Hyperlocal Enquiries — opens these screens (DEC-222).'],
        'sls.enqr.reference_vw' => ['SLS', 'ENQR', 'Menu: Sales › Enquiries: Reference Enquiries — opens these screens (DEC-222).'],
        'sls.enqr.unassigned_long_vw' => ['SLS', 'ENQR', 'Menu: Sales › Enquiries: Unassigned Long Enquiries — opens these screens (DEC-222).'],
        'sls.enqr.unassigned_quick_vw' => ['SLS', 'ENQR', 'Menu: Sales › Enquiries: Unassigned Quick Enquiries — opens these screens (DEC-222).'],
        'sls.enqr.virtual_vw' => ['SLS', 'ENQR', 'Menu: Sales › Enquiries: Virtual Number Enquiries — opens these screens (DEC-222).'],
        'sls.enqr.vw' => ['SLS', 'ENQR', 'Menu: Sales › Enquiries: Add New Enquiry, Master Enquiry List, Xceler8 Fresh Enquiries, Duplicate Enquiries, Campaign — opens these screens (DEC-222).'],
        'sls.enqr.wapp_vw' => ['SLS', 'ENQR', 'Menu: Sales › Enquiries: WhatsApp Campaign Enquiries — opens these screens (DEC-222).'],
        'sls.exch.bkng_vw' => ['SLS', 'SLS_EXCH', 'Menu: Sales › Exchange › Booking Stage: Int in Exchange, Int in Scrappage, Not Interested — opens these screens (DEC-222).'],
        'sls.exch.enq_vw' => ['SLS', 'SLS_EXCH', 'Menu: Sales › Exchange › Enquiry Stage: Int in Exchange, Int in Scrappage, Not Interested — opens these screens (DEC-222).'],
        'sls.fin.bkng_payout_vw' => ['SLS', 'FIN', 'Menu: Sales › Finance › Booking Stage: Payout — opens these screens (DEC-222).'],
        'sls.fin.bkng_retail_vw' => ['SLS', 'FIN', 'Menu: Sales › Finance › Booking Stage: Retail — opens these screens (DEC-222).'],
        'sls.fin.bkng_vw' => ['SLS', 'FIN', 'Menu: Sales › Finance › Booking Stage: Int in Finance, Not Interested — opens these screens (DEC-222).'],
        'sls.fin.enq_vw' => ['SLS', 'FIN', 'Menu: Sales › Finance › Enquiry Stage: Int in Finance, Not Interested — opens these screens (DEC-222).'],
        'sls.quot.vw' => ['SLS', 'QUOT', 'Menu: Sales › Quotation: Quotation List, Approved Quotations (hidden for now) — opens these screens (DEC-222).'],
        'sls.rfnd.bcnl_refunded_vw' => ['SLS', 'RFND', 'Menu: Sales › Refund › Booking Cancellation: Refunded Bookings — opens these screens (DEC-222).'],
        'sls.rfnd.bcnl_rejected_vw' => ['SLS', 'RFND', 'Menu: Sales › Refund › Booking Cancellation: Rejected Bookings — opens these screens (DEC-222).'],
        'sls.rfnd.bcnl_requested_vw' => ['SLS', 'RFND', 'Menu: Sales › Refund › Booking Cancellation: Requested Bookings — opens these screens (DEC-222).'],
        'sls.rfnd.crec_refunded_vw' => ['SLS', 'RFND', 'Menu: Sales › Refund › Customer Reconciliation: Refunded (hidden for now) — opens these screens (DEC-222).'],
        'sls.rfnd.crec_rejected_vw' => ['SLS', 'RFND', 'Menu: Sales › Refund › Customer Reconciliation: Rejected (hidden for now) — opens these screens (DEC-222).'],
        'sls.rfnd.crec_requested_vw' => ['SLS', 'RFND', 'Menu: Sales › Refund › Customer Reconciliation: Requested (hidden for now) — opens these screens (DEC-222).'],
        'sls.trxn.pend_vw' => ['SLS', 'TRXN', 'Menu: Sales › Transactions › Pending: Payment, Invoices, Insurance, RTO, Registration Number, Deliveries, Financier Delivery Order — opens these screens (DEC-222).'],
        'sls.trxn.vw' => ['SLS', 'TRXN', 'Menu: Sales › Transactions: Transaction List, Ready To Invoice, RTO Agent Tracker (hidden for now), Brokerage (hidden for now), Erroneous Entries (hidden for now) — opens these screens (DEC-222).'],
    ];

    /** The old menu-level codes the sheet replaces. */
    private const REMOVED = [
        'org.gen.menu_vw', 'veh.gen.menu_vw', 'prc.gen.menu_vw', 'sls.enqr.quik_vw', 'sls.enqr.long_vw',
        'sls.enqr.exchange_vw', 'sls.enqr.finance_vw', 'sls.pend.vw', 'sls.bkng.insurance_vw', 'sls.bkng.exchange_vw',
        'sls.bkng.finance_vw', 'sls.bkng.finance_retail_vw', 'sls.bkng.finance_payout_vw',
        'sls.bkng.refund_request_vw', 'sls.bkng.refunded_vw', 'sls.bkng.refund_reject_vw', 'sls.account.vw',
        'sls.account.reco_vw', 'sls.fee.vw', 'utl.import.adm_vw', 'utl.import.sls_vw', 'utl.import.service_vw',
        'utl.import.spare_vw', 'sls.actv.vw', 'sls.alrt.vw', 'sls.outs.vw', 'sls.crmv.vw', 'acc.cshr.vw', 'sls.fee.cr',
        'sls.fee.ap',
    ];

    private function backupFile(): string
    {
        return storage_path('app/private/migration-backups/dec222-'.DB::connection()->getDatabaseName().'.json');
    }

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process') || ! Schema::hasTable('xlr8_iam_module')) {
            return;
        }
        $removedIds = DB::table('xlr8_iam_permissions')->whereIn('name', self::REMOVED)->pluck('id')->all();
        $roles = DB::table('xlr8_admin_designation')->where('guard_name', 'web')->where('name', '!=', 'superadmin')->pluck('id')->all();
        $userType = (new User)->getMorphClass();
        File::ensureDirectoryExists(dirname($this->backupFile()));
        File::put($this->backupFile(), json_encode([
            'permissions' => DB::table('xlr8_iam_permissions')->whereIn('id', $removedIds)->get()->map(fn ($r) => (array) $r)->all(),
            'role_has_permissions' => DB::table('xlr8_iam_role_has_permissions')->where(fn ($q) => $q->whereIn('permission_id', $removedIds)->orWhereIn('role_id', $roles))->get()->map(fn ($r) => (array) $r)->all(),
            'model_has_permissions' => DB::table('xlr8_iam_model_has_permissions')->where(fn ($q) => $q->whereIn('permission_id', $removedIds)->orWhere('model_type', $userType))->get()->map(fn ($r) => (array) $r)->all(),
            'denials' => Schema::hasTable('xlr8_iam_user_permission_denials') ? DB::table('xlr8_iam_user_permission_denials')->get()->map(fn ($r) => (array) $r)->all() : [],
        ], JSON_PRETTY_PRINT));

        $now = now();
        foreach (self::MODULES as $code => $name) {
            if (! DB::table('xlr8_iam_module')->where('code', $code)->exists()) {
                DB::table('xlr8_iam_module')->insert(['code' => $code, 'name' => $name, 'description' => $name.' (DEC-222)', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        foreach (self::PROCESSES as [$module, $code, $name]) {
            if (! DB::table('xlr8_iam_process')->where('code', $code)->exists()) {
                DB::table('xlr8_iam_process')->insert(['module_code' => $module, 'code' => $code, 'name' => $name, 'description' => $name.' (DEC-222)', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        $superadmin = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');
        foreach (self::PERMISSIONS as $name => [$module, $process, $description]) {
            $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id')
                ?? DB::table('xlr8_iam_permissions')->insertGetId(['name' => $name, 'guard_name' => 'web', 'module_code' => $module, 'process_code' => $process,
                    'description' => $description, 'created_at' => $now, 'updated_at' => $now]);
            if ($superadmin && ! DB::table('xlr8_iam_role_has_permissions')->where(['permission_id' => $id, 'role_id' => $superadmin])->exists()) {
                DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $superadmin]);
            }
        }
        DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $removedIds)->delete();
        DB::table('xlr8_iam_model_has_permissions')->whereIn('permission_id', $removedIds)->delete();
        if (Schema::hasTable('xlr8_iam_user_permission_denials')) {
            DB::table('xlr8_iam_user_permission_denials')->whereIn('permission_id', $removedIds)->delete();
        }
        DB::table('xlr8_iam_permissions')->whereIn('id', $removedIds)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $report = app(DesignationPermissionMapService::class)->apply();
        if ($report['unknown'] !== []) {
            throw new RuntimeException('DEC-222: config/designation_permissions.php names unknown codes: '.implode(', ', $report['unknown']));
        }
    }

    public function down(): void
    {
        if (! File::exists($this->backupFile()) || ! Schema::hasTable('xlr8_iam_permissions')) {
            return;
        }
        $backup = json_decode((string) File::get($this->backupFile()), true) ?: [];
        DB::transaction(function () use ($backup): void {
            // the sheet codes that existed before DEC-222 stay; only the minted ones go
            $existedBefore = ['acc.exec.vw', 'sls.bkng.vw', 'sls.clam.vw', 'sls.enqr.hyperlocal_vw', 'sls.enqr.reference_vw', 'sls.enqr.virtual_vw',
                'sls.enqr.vw', 'sls.enqr.wapp_vw', 'sls.quot.vw'];
            $newIds = DB::table('xlr8_iam_permissions')->whereIn('name', array_diff(array_keys(self::PERMISSIONS), $existedBefore))->pluck('id')->all();
            $roles = DB::table('xlr8_admin_designation')->where('guard_name', 'web')->where('name', '!=', 'superadmin')->pluck('id')->all();
            DB::table('xlr8_iam_role_has_permissions')->whereIn('role_id', $roles)->delete();
            DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $newIds)->delete();
            DB::table('xlr8_iam_model_has_permissions')->where('model_type', (new User)->getMorphClass())->delete();
            DB::table('xlr8_iam_permissions')->whereIn('id', $newIds)->delete();
            foreach (self::PROCESSES as [$module, $code]) {
                DB::table('xlr8_iam_process')->where('module_code', $module)->where('code', $code)->delete();
            }
            DB::table('xlr8_iam_module')->whereIn('code', array_keys(self::MODULES))->delete();
            foreach ($backup['permissions'] ?? [] as $row) {
                DB::table('xlr8_iam_permissions')->insertOrIgnore($row);
            }
            foreach (['role_has_permissions' => 'xlr8_iam_role_has_permissions', 'model_has_permissions' => 'xlr8_iam_model_has_permissions',
                'denials' => 'xlr8_iam_user_permission_denials'] as $key => $table) {
                if (Schema::hasTable($table)) {
                    foreach (array_chunk($backup[$key] ?? [], 500) as $rows) {
                        DB::table($table)->insertOrIgnore($rows);
                    }
                }
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
