<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-210 (owner 21-10, `docs/permissions.xlsx`): the new menu / screen permissions of the sheet "Menu Map" (codes
 * normalised to DEC-104, mapping in the decision log), their IAM processes, and the sheet "role with permission" granted
 * to its designations (by code). Superadmin gets every new code; `prc.gen.menu_vw` goes to every designation so the Price
 * List stays in everyone's menu (it was shown to all, DEC-081). Grants are only added, never removed; idempotent.
 * down() removes the new permissions (with their grants) and processes; grants of codes that existed before stay.
 */
return new class extends Migration
{
    /** module => [process => name] */
    private const PROCESSES = [
        'ORG' => ['ORG_GEN' => 'Organization (general)'],
        'PRC' => ['PRC_GEN' => 'Pricing (general)'],
        'SLS' => ['PEND' => 'Pending lists', 'ACCOUNT' => 'Sales accounts'],
    ];

    /** permission => [module, process, description] */
    private const PERMISSIONS = [
        'org.gen.menu_vw' => ['ORG', 'ORG_GEN', 'Open the Foundation screens (branch, location, department, division, designation, vertical) read-only (Organization).'],
        'veh.gen.menu_vw' => ['VEH', 'VEH_GEN', 'Open the Vehicles Info screens (segment, sub segment, model, variant, content, compare) read-only (Vehicle).'],
        'prc.gen.menu_vw' => ['PRC', 'PRC_GEN', 'See the Price List menu (Pricing).'],
        'sls.enqr.hyperlocal_vw' => ['SLS', 'ENQR', 'Open the Hyperlocal enquiry list (Sales).'],
        'sls.enqr.reference_vw' => ['SLS', 'ENQR', 'Open the Reference enquiry list (Sales).'],
        'sls.enqr.virtual_vw' => ['SLS', 'ENQR', 'Open the Virtual Number enquiry list (Sales).'],
        'sls.enqr.wapp_vw' => ['SLS', 'ENQR', 'Open the WhatsApp Campaign enquiry list (Sales).'],
        'sls.enqr.quik_vw' => ['SLS', 'ENQR', 'Open the assigned / unassigned quick enquiry lists (Sales).'],
        'sls.enqr.long_vw' => ['SLS', 'ENQR', 'Open the assigned / unassigned long enquiry lists (Sales).'],
        'sls.enqr.exchange_vw' => ['SLS', 'ENQR', 'Open the enquiry-stage exchange / scrappage lists (Sales).'],
        'sls.enqr.finance_vw' => ['SLS', 'ENQR', 'Open the enquiry-stage finance lists (Sales).'],
        'sls.pend.vw' => ['SLS', 'PEND', 'Open the pending lists (pending in Xceler8 / DMS, payment, invoices, insurance, RTO, registration, deliveries, DO) (Sales).'],
        'sls.bkng.insurance_vw' => ['SLS', 'BKNG', 'Open the pending insurance list (Sales).'],
        'sls.bkng.exchange_vw' => ['SLS', 'BKNG', 'Open the booking-stage exchange / scrappage lists (Sales).'],
        'sls.bkng.finance_vw' => ['SLS', 'BKNG', 'Open the booking-stage finance lists (interested / not interested) (Sales).'],
        'sls.bkng.finance_retail_vw' => ['SLS', 'BKNG', 'Open the finance retail list (Sales).'],
        'sls.bkng.finance_payout_vw' => ['SLS', 'BKNG', 'Open the finance payout lists (Sales).'],
        'sls.bkng.refund_request_vw' => ['SLS', 'BKNG', 'Open the refund-requested booking list (Sales).'],
        'sls.bkng.refunded_vw' => ['SLS', 'BKNG', 'Open the refunded booking list (Sales).'],
        'sls.bkng.refund_reject_vw' => ['SLS', 'BKNG', 'Open the refund-rejected booking list (Sales).'],
        'sls.account.vw' => ['SLS', 'ACCOUNT', 'Open the receipt / journal voucher lists and the cashier menus (Sales).'],
        'sls.account.reco_vw' => ['SLS', 'ACCOUNT', 'Open the cash collection / deposit reconciliation screens (Sales).'],
        'sls.fee.vw' => ['SLS', 'FEE', 'See the fee collection menu (Sales).'],
        'utl.import.adm_vw' => ['UTL', 'IMPORT', 'Open the Admin import hub (Utilities).'],
        'utl.import.sls_vw' => ['UTL', 'IMPORT', 'Open the Sales import hub (Utilities).'],
        'utl.import.service_vw' => ['UTL', 'IMPORT', 'Open the Service import hub (Utilities).'],
        'utl.import.spare_vw' => ['UTL', 'IMPORT', 'Open the Spares import hub (Utilities).'],
    ];

    /** The sheet "role with permission", designation code => codes (normalised, DEC-210). */
    private const ROLE_GRANTS = [
        'ACS_EXE' => ['sls.account.vw', 'sls.bkng.refund_request_vw', 'sls.bkng.refunded_vw', 'sls.bkng.refund_reject_vw'],
        'ACS_MGR' => ['sls.account.vw', 'sls.bkng.refund_request_vw', 'sls.bkng.refunded_vw', 'sls.bkng.refund_reject_vw'],
        'AST_ACC_MGR' => ['sls.account.vw', 'sls.bkng.refund_request_vw', 'sls.bkng.refunded_vw', 'sls.bkng.refund_reject_vw', 'sls.bkng.payment', 'sls.bkng.invoice'],
        'BO_EXE' => ['sls.bkng.dms', 'sls.pend.vw'],
        'BO_MGR' => ['sls.bkng.dms', 'sls.pend.vw'],
        'CRE' => self::CRM_ENQUIRY,
        'CRM' => self::CRM_ENQUIRY,
        'CXM' => self::CRM_ENQUIRY,
        'HR_EXE' => ['org.gen.menu_vw', 'veh.gen.menu_vw', 'org.user.vw'],
        'HR_MGR' => ['org.gen.menu_vw', 'veh.gen.menu_vw', 'org.user.vw'],
        'ADM_EXE' => ['org.gen.menu_vw', 'veh.gen.menu_vw', 'org.user.vw'],
        'ADM_MGR' => ['org.gen.menu_vw', 'veh.gen.menu_vw', 'org.user.vw', 'utl.import.adm_vw', 'utl.import.sls_vw', 'utl.import.service_vw', 'utl.import.spare_vw'],
        'AST_ADM_MGR' => ['org.gen.menu_vw', 'veh.gen.menu_vw', 'org.user.vw'],
        'INS_ADV_FLD' => ['sls.bkng.insurance_vw'],
        'INS_ADV_TEL' => ['sls.bkng.insurance_vw'],
        'INS_COORD' => ['sls.bkng.insurance_vw'],
        'INS_MGR' => ['sls.bkng.insurance_vw'],
        'VFN_EXE' => ['sls.pend.vw', 'sls.enqr.finance_vw', 'sls.bkng.finance_vw'],
        'VFN_MGR' => ['sls.pend.vw', 'sls.enqr.finance_vw', 'sls.bkng.finance_vw', 'sls.bkng.finance_retail_vw', 'sls.bkng.finance_payout_vw'],
        'UCAR_MGR' => self::USED_CAR,
        'UCAR_PRC_MGR' => self::USED_CAR,
        'UCAR_RFRB_EXE' => self::USED_CAR,
        'UCAR_SLS_CONS' => self::USED_CAR,
        'SLS_CONS' => self::SALES,
        'SLS_MGR' => self::SALES,
        'SLS_CSH' => ['sls.account.vw'],
    ];

    private const CRM_ENQUIRY = ['sls.enqr.hyperlocal_vw', 'sls.enqr.reference_vw', 'sls.enqr.virtual_vw', 'sls.enqr.wapp_vw',
        'sls.enqr.quik_vw', 'sls.enqr.long_vw', 'sls.enqr.finance_vw', 'sls.enqr.exchange_vw', 'sls.enqr.vw', 'sls.quot.vw'];

    private const USED_CAR = ['sls.enqr.exchange_vw', 'sls.bkng.exchange_vw'];

    private const SALES = ['sls.quot.vw', 'sls.enqr.vw', 'sls.cmpn.vw', 'sls.bkng.vw', 'sls.bkng.dms', 'sls.pend.vw', 'sls.bkng.invoice',
        'sls.actv.vw', 'sls.enqr.exchange_vw', 'sls.bkng.exchange_vw', 'sls.enqr.finance_vw', 'sls.bkng.finance_vw'];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $now = now();
        foreach (self::PROCESSES as $module => $processes) {
            foreach ($processes as $code => $name) {
                if (! DB::table('xlr8_iam_process')->where('code', $code)->exists()) {
                    DB::table('xlr8_iam_process')->insert(['module_code' => $module, 'code' => $code, 'name' => $name,
                        'description' => $name.' (DEC-210)', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }

        $hasDescription = Schema::hasColumn('xlr8_iam_permissions', 'description');
        $superadmin = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');
        foreach (self::PERMISSIONS as $name => [$module, $process, $description]) {
            $row = ['name' => $name, 'guard_name' => 'web', 'module_code' => $module, 'process_code' => $process,
                'created_at' => $now, 'updated_at' => $now];
            if ($hasDescription) {
                $row['description'] = $description;
            }
            $id = $this->permissionId($name) ?? DB::table('xlr8_iam_permissions')->insertGetId($row);
            if ($superadmin) {
                $this->grantRole($id, (int) $superadmin);
            }
        }

        foreach (self::ROLE_GRANTS as $designation => $codes) {
            $roleId = DB::table('xlr8_admin_designation')->where('code', $designation)->where('guard_name', 'web')->value('id');
            if (! $roleId) {
                continue;
            }
            foreach (array_unique($codes) as $code) {
                $id = $this->permissionId($code);
                if ($id) {
                    $this->grantRole($id, (int) $roleId);
                }
            }
        }

        // DEC-210 #3: the Price List was in every user's menu — keep it so on deploy
        $priceList = $this->permissionId('prc.gen.menu_vw');
        if ($priceList) {
            foreach (DB::table('xlr8_admin_designation')->where('guard_name', 'web')->whereNull('deleted_at')->pluck('id') as $roleId) {
                $this->grantRole($priceList, (int) $roleId);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions')) {
            return;
        }
        foreach (array_keys(self::PERMISSIONS) as $name) {
            $id = $this->permissionId($name);
            if ($id) {
                DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->delete();
                DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->delete();
                DB::table('xlr8_iam_permissions')->where('id', $id)->delete();
            }
        }
        foreach (self::PROCESSES as $module => $processes) {
            DB::table('xlr8_iam_process')->where('module_code', $module)->whereIn('code', array_keys($processes))->delete();
        }
        // Grants of codes that existed before (sls.bkng.payment, sls.enqr.vw …) stay: removing them could take away
        // grants the owner made by hand.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function permissionId(string $name): ?int
    {
        $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id');

        return $id ? (int) $id : null;
    }

    private function grantRole(int $permissionId, int $roleId): void
    {
        if (! DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $permissionId)->where('role_id', $roleId)->exists()) {
            DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }
    }
};
