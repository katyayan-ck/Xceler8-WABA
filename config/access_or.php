<?php

/*
|--------------------------------------------------------------------------
| OR doors (DEC-210; codes from the owner's latest sheet latest_permissions.xlsx, DEC-222)
|--------------------------------------------------------------------------
| Extra permissions that ALSO open an admin route, OR'ed with the code the route already checks. Read by
| App\Services\IAM\AccessMap::doorFor() and applied by the EnforceAccessRule middleware (DEC-179): a user holding one of
| `any` is let in and, for that request only, holds the `opens` codes (the route's existing gate / action checks follow).
| A user holding none of `any` is untouched — the route's own check applies. An active access-map rule wins over a door.
|
|   'route.name' => ['opens' => [existing codes], 'any' => [code => null | [request field => [allowed values]]]]
|
| Only the screens the menu opens and their read-only list / detail / data routes have doors; saving, editing and
| approving keep their own permissions. DEC-222: the `any` codes are the menu codes of the latest sheet — the code that
| shows a menu entry opens the screen it links to. tests/Feature/IAM/AccessOrDoorTest checks every route and code exists.
*/

$doors = [];
$add = function (array $routes, array $opens, array $any) use (&$doors): void {
    foreach ($routes as $route) {
        $door = $doors[$route] ?? ['opens' => [], 'any' => []];
        $door['opens'] = array_values(array_unique(array_merge($door['opens'], $opens)));
        foreach ($any as $code => $limit) {
            if (is_int($code)) {
                [$code, $limit] = [$limit, null];
            }
            if (array_key_exists($code, $door['any']) && $door['any'][$code] !== null && $limit !== null) {
                $limit = array_merge_recursive($door['any'][$code], $limit);
            } elseif (array_key_exists($code, $door['any']) && $door['any'][$code] === null) {
                $limit = null;
            }
            $door['any'][$code] = $limit;
        }
        $doors[$route] = $door;
    }
};

// Admin → Utilities: adm.utl.vw (DEC-222)
$add(['utils.templates.index'], ['utl.tpl.vw'], ['adm.utl.vw']);
$add(['utils.settings.index'], ['utl.settings.mg', 'prc.wkfl.mg'], ['adm.utl.vw']);   // the page; each tab's save keeps its right
$add(['utils.keyword-master.index', 'utils.keyword-master.search', 'utils.keyword-master.details',
    'utils.key-value.index', 'utils.key-value.search', 'utils.key-value.details',
    'utils.synonyms.index', 'utils.workbook-headers.index', 'utils.form-labels.index'], ['utl.settings.vw'], ['adm.utl.vw']);
$add(['system.audit-log.index'], ['sys.audt.vw'], ['adm.utl.vw']);

// Admin → Foundation: adm.fndn.vw opens each screen read-only
foreach (['branch' => 'brch', 'location' => 'locn', 'department' => 'dept', 'division' => 'divn', 'designation' => 'desg', 'vertical' => 'vert'] as $screen => $process) {
    $add(["org.{$screen}.index", "org.{$screen}.search", "org.{$screen}.details"], ["org.{$process}.vw"], ['adm.fndn.vw']);
}

// Admin → Vehicles Info: adm.veh.vw
$add(['vehicle.segment.index', 'vehicle.segment.search', 'vehicle.segment.details',
    'vehicle.sub-segment.index', 'vehicle.sub-segment.search', 'vehicle.sub-segment.details'], ['veh.seg.vw'], ['adm.veh.vw']);
$add(['vehicle.model.index'], ['veh.mdl.vw'], ['adm.veh.vw']);
$add(['vehicle.variant.index', 'vehicle.variant.search', 'vehicle.variant.details'], ['veh.var.vw'], ['adm.veh.vw']);
$add(['vehicle.variant.status', 'vehicle.variant.status-rows', 'vehicle.variant.status-export', 'vehicle.variant.status-import-status'], ['veh.var.vw'], ['adm.veh.vw']);   // DEC-233
$add(['vehicle.content.index', 'vehicle.content.model', 'vehicle.content.trim'], ['veh.cont.vw'], ['adm.veh.vw']);
$add(['vehicle.compare'], ['veh.cmpr.vw'], ['adm.veh.vw']);

// Admin → Pricing: adm.prc.vw opens the process page, the look-up, every master and the recalculation log read-only
$add(['pricing.workflow.index', 'pricing.workflow.status', 'pricing.lookup'], ['prc.wkfl.vw'], ['adm.prc.vw']);
// DEC-236: the pricing run (wizard, unpriced report, results / export downloads) — read-only for adm.prc.vw
$add(['pricing.workflow.run.index', 'pricing.workflow.run.unpriced', 'pricing.workflow.run.results', 'pricing.workflow.run.results-all', 'pricing.workflow.run.export-download'], ['prc.wkfl.vw'], ['adm.prc.vw']);
$add(['pricing.masters.index', 'pricing.masters.rows'], ['prc.dlrc.vw', 'prc.dbrk.vw', 'prc.rsa.vw', 'prc.shld.vw', 'prc.corp.vw',
    'prc.exch.vw', 'prc.lylt.vw', 'prc.rtor.vw', 'prc.insr.vw', 'prc.inco.vw', 'prc.inpf.vw', 'prc.inad.vw', 'prc.accs.vw'], ['adm.prc.vw']);
$add(['pricing.recalculation-log'], ['prc.rclc.vw'], ['adm.prc.vw']);

// Admin → Users Info: adm.usr.vw. DEC-213: the Employee screen keeps its org.empl.* checks; the User permissions open it too
$add(['org.person.index', 'org.person.search', 'org.person.details'], ['org.prsn.vw'], ['adm.usr.vw', 'org.user.vw']);
$add(['org.user.index', 'org.user.search', 'org.user.details', 'org.user.show'], ['org.user.vw'], ['adm.usr.vw']);
$add(['org.employee.index', 'org.employee.search', 'org.employee.details'], ['org.empl.vw'], ['adm.usr.vw', 'org.user.vw']);
$add(['org.employee.create', 'org.employee.store', 'org.employee.persons'], ['org.empl.cr'], ['org.user.cr']);
$add(['org.employee.edit', 'org.employee.update'], ['org.empl.ed'], ['org.user.ed']);
$add(['org.employee.destroy'], ['org.empl.dl'], ['org.user.dl']);

// Admin → RBAC: adm.rbac.vw
foreach (['module', 'process', 'permission'] as $screen) {
    $add(["iam.{$screen}.index", "iam.{$screen}.search", "iam.{$screen}.details"], ['iam.rbac.vw'], ['adm.rbac.vw']);
}

// Sales → Enquiries. Add New Enquiry opens for sls.enqr.vw (DEC-210 #4, kept); Campaign opens for sls.enqr.vw (DEC-222)
$add(['sales.enquiry.create', 'sales.enquiry.store'], ['sls.enqr.cr'], ['sls.enqr.vw']);
$add(['sales.campaign.index'], ['sls.cmpn.vw'], ['sls.enqr.vw']);
// enquiry lists: the page, an enquiry's view, and the shared grid limited to the list types of the code held
foreach ([
    'sls.enqr.hyperlocal_vw' => [['sales.enquiry.hyperlocal'], ['hyperlocal']],
    'sls.enqr.reference_vw' => [['sales.enquiry.reference'], ['reference']],
    'sls.enqr.virtual_vw' => [['sales.enquiry.virtual-number'], ['virtual']],
    'sls.enqr.wapp_vw' => [['sales.enquiry.whatsapp-campaign'], ['whatsapp']],
    'sls.enqr.unassigned_quick_vw' => [['sales.enquiry.unassigned-quick'], ['unassigned_quick']],
    'sls.enqr.assigned_quick_vw' => [['sales.enquiry.assigned-quick'], ['assigned_quick']],
    'sls.enqr.unassigned_long_vw' => [['sales.enquiry.unassigned-long'], ['unassigned_long']],
    'sls.enqr.assigned_long_vw' => [['sales.enquiry.assigned-long'], ['assigned_long']],
    'sls.bkng.pend_vw' => [['sales.enquiry.otf-bookings', 'sales.enquiry.otf.show', 'sales.enquiry.pending-in-dms'], ['otf', 'pending_in_dms']],
    'sls.crm.vrfn_vw' => [['sales.enquiry.lost'], ['lost-enquiries']],
    'sls.exch.enq_vw' => [['sales.enquiry.exchange.int-in-exchange', 'sales.enquiry.exchange.int-in-scrappage',
        'sales.enquiry.exchange.not-interested', 'sales.enquiry.exchange.view'], ['exchange', 'scrappage', 'exchange_not_interested']],
    'sls.fin.enq_vw' => [['sales.enquiry.finance.int-in-finance', 'sales.enquiry.finance.not-interested',
        'sales.enquiry.finance.view'], ['finance', 'finance_not_interested']],
] as $code => [$routes, $listTypes]) {
    $add([...$routes, 'sales.enquiry.view'], ['sls.enqr.vw'], [$code]);
    $add(['sales.enquiry.grid-data'], ['sls.enqr.vw'], [$code => ['list_type' => $listTypes]]);
}

// Sales → Booking: Pending Payment Bookings for sls.bkng.vw; Pending DMS Data for sls.bkng.pend_vw
$add(['sales.booking.pending-payment'], ['sls.bkng.payment'], ['sls.bkng.vw']);
$add(['sales.booking.pending-dms'], ['sls.bkng.dms'], ['sls.bkng.pend_vw']);

// Sales → Transactions: the lists (sls.trxn.vw) and the pending lists (sls.trxn.pend_vw)
$add(['sales.booking.otf-form', 'sales.booking.ready-to-invoice'], ['sls.bkng.invoice'], ['sls.trxn.vw']);
foreach (['pending-payment' => 'sls.bkng.payment', 'pending-invoices' => 'sls.bkng.invoice', 'pending-insurance' => 'sls.bkng.insurance',
    'pending-rto' => 'sls.bkng.rto', 'pending-registration' => 'sls.bkng.registration', 'pending-deliveries' => 'sls.bkng.delivery',
    'pending-do' => 'sls.bkng.do'] as $list => $code) {
    $add(["sales.booking.{$list}"], [$code], ['sls.trxn.pend_vw']);
}

// Sales → CRM Sales → Feedback: the survey work-lists and the New Booking list
$add(['sales.feedback.index'], ['sls.fdbk.vw'], ['sls.crm.fdbk_vw']);
$add(['crm-sales.feedback.new-booking'], ['sls.bkng.vw'], ['sls.crm.fdbk_vw']);

// Sales → Exchange / Finance → Booking Stage
$add(['sales.booking.exchange', 'sales.booking.scrappage', 'sales.booking.exchange.not-interested'], ['sls.bkng.exchange'], ['sls.exch.bkng_vw']);
$add(['sales.booking.scrappage-view'], ['sls.bkng.vw'], ['sls.exch.bkng_vw']);
$add(['sales.booking.finance', 'sales.booking.finance.not-interested', 'sales.booking.finance.view'], ['sls.bkng.finance'], ['sls.fin.bkng_vw']);
$add(['sales.booking.finance.retail', 'sales.booking.finance.view'], ['sls.bkng.finance'], ['sls.fin.bkng_retail_vw']);
$add(['sales.booking.finance.payout', 'sales.booking.finance.payout.completed', 'sales.booking.finance.view'], ['sls.bkng.finance'], ['sls.fin.bkng_payout_vw']);

// Sales → Refund → Booking Cancellation
$add(['sales.booking.refund.requested', 'sales.booking.refund-view'], ['sls.bkng.refund'], ['sls.rfnd.bcnl_requested_vw']);
$add(['sales.booking.refunded'], ['sls.bkng.refund'], ['sls.rfnd.bcnl_refunded_vw']);
$add(['sales.booking.refunded-view'], ['sls.bkng.vw'], ['sls.rfnd.bcnl_refunded_vw']);
$add(['sales.booking.rejected', 'sales.booking.rejected-view'], ['sls.bkng.refund'], ['sls.rfnd.bcnl_rejected_vw']);

// Accounts → Manager: the receipt and journal voucher lists read-only
$add(['accounts.receipt.index', 'accounts.receipt.show', 'accounts.receipt.print', 'accounts.receipt.browser-print'], ['acc.rcpt.vw'], ['acc.mgr.rcpt_vw']);
$add(['accounts.journal-voucher.index'], ['acc.jrvch.vw'], ['acc.mgr.jv_vw']);

// Imports: one code per hub
$add(['utils.import.admin'], ['utl.import.vw'], ['imp.admin.vw']);
$add(['utils.import.sales', 'utils.import.rto-runs'], ['utl.import.vw'], ['imp.sales.vw']);   // DEC-221: the page's RTO runs
$add(['utils.import.service'], ['utl.import.vw'], ['imp.service.vw']);
$add(['utils.import.spares'], ['utl.import.vw'], ['imp.spares.vw']);

return $doors;
