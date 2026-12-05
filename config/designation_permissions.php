<?php

/*
|--------------------------------------------------------------------------
| Designation → permission mapping (DEC-222, owner 29-10: strictly `latest_permissions.xlsx`, sheet "role with permission")
|--------------------------------------------------------------------------
| The ONLY source of what each designation (Spatie role) holds: the menu codes of the latest sheet, folded into
| `{module}.{process}.{activity}` (DEC-104: `sls.rfnd.bcnl.requested.vw` → `sls.rfnd.bcnl_requested_vw`, `prcl.vw` →
| `prc.gen.prcl_vw`). A designation not listed — or listed as "Dashboard only" — holds nothing; the superadmin is never
| listed (it bypasses every check, Gate::before). Each menu code also opens the screens its entries link to
| (config/access_or.php); action rights (create / edit / approve …) are not in the sheet, so no designation holds one.
|
| Applied by migration 2026_10_29_100000_latest_menu_permissions_dec222 (existing databases) and by RolePermissionSeeder
| (fresh installs). To change it later, edit this list and run `php artisan iam:apply-designation-permissions --apply`.
| tests/Feature/IAM/DesignationPermissionMapTest checks every code and designation.
*/

return [
    'ACS_EXE' => ['sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw'],
    'ACS_MGR' => ['sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw', 'acc.mgr.rcpt_vw', 'acc.mgr.jv_vw', 'acc.cshr.sls_vw', 'acc.cshr.svc_vw'],
    'AST_ACC_MGR' => ['sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw'],
    'BO_EXE' => ['prc.gen.prcl_vw', 'sls.bkng.vw', 'sls.bkng.pend_vw', 'sls.trxn.vw', 'sls.trxn.pend_vw', 'sls.clam.vw', 'sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw', 'imp.sales.vw'],
    'BO_MGR' => ['prc.gen.prcl_vw', 'sls.bkng.vw', 'sls.bkng.pend_vw', 'sls.trxn.vw', 'sls.trxn.pend_vw', 'sls.clam.vw', 'sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw', 'imp.sales.vw'],
    'BR_MGR' => ['prc.gen.prcl_vw', 'sls.enqr.vw', 'sls.enqr.hyperlocal_vw', 'sls.enqr.reference_vw', 'sls.enqr.virtual_vw', 'sls.enqr.wapp_vw', 'sls.enqr.unassigned_quick_vw', 'sls.enqr.assigned_quick_vw', 'sls.enqr.unassigned_long_vw', 'sls.enqr.assigned_long_vw', 'sls.quot.vw', 'sls.bkng.vw', 'sls.bkng.pend_vw', 'sls.trxn.vw', 'sls.trxn.pend_vw', 'sls.crm.fdbk_vw', 'sls.crm.vrfn_vw', 'sls.crm.vw', 'sls.exch.enq_vw', 'sls.exch.bkng_vw', 'sls.fin.enq_vw', 'sls.fin.bkng_vw', 'sls.fin.bkng_retail_vw', 'sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw', 'sls.clam.vw', 'waba.winb.mg', 'waba.wdsh.vw'],
    'CEO' => ['adm.fndn.vw', 'adm.veh.vw', 'adm.usr.vw', 'prc.gen.prcl_vw', 'sls.enqr.vw', 'sls.enqr.hyperlocal_vw', 'sls.enqr.reference_vw', 'sls.enqr.virtual_vw', 'sls.enqr.wapp_vw', 'sls.enqr.unassigned_quick_vw', 'sls.enqr.assigned_quick_vw', 'sls.enqr.unassigned_long_vw', 'sls.enqr.assigned_long_vw', 'sls.quot.vw', 'sls.bkng.vw', 'sls.bkng.pend_vw', 'sls.trxn.vw', 'sls.trxn.pend_vw', 'sls.crm.fdbk_vw', 'sls.crm.vrfn_vw', 'sls.crm.vw', 'sls.exch.enq_vw', 'sls.exch.bkng_vw', 'sls.fin.enq_vw', 'sls.fin.bkng_vw', 'sls.fin.bkng_retail_vw', 'sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw', 'sls.clam.vw', 'acc.mgr.rcpt_vw', 'acc.mgr.jv_vw', 'acc.cshr.sls_vw', 'acc.cshr.svc_vw', 'imp.admin.vw', 'imp.sales.vw', 'imp.service.vw', 'imp.spares.vw', 'adm.prc.vw', 'prc.wkfl.mg', 'prc.wkfl.vw', 'waba.winb.mg', 'waba.wdsh.vw',
        // DEC-344 (owner 29-11): the rights the CEO holds on production (granted on the Designation screen)
        'acc.mgr.vw', 'ins.gen.im', 'org.brch.cr', 'org.brch.dl', 'org.brch.ed', 'org.brch.vw', 'org.dept.cr',
        'org.dept.dl', 'org.dept.ed', 'org.dept.vw', 'org.desg.cr', 'org.desg.dl', 'org.desg.ed', 'org.desg.vw',
        'org.divn.cr', 'org.divn.dl', 'org.divn.ed', 'org.divn.vw', 'org.empl.cr', 'org.empl.dl', 'org.empl.ed',
        'org.empl.vw', 'org.entity.mg', 'org.locn.cr', 'org.locn.dl', 'org.locn.ed', 'org.locn.vw', 'org.prsn.cr',
        'org.prsn.dl', 'org.prsn.ed', 'org.prsn.vw', 'org.user.cr', 'org.user.dl', 'org.user.ed', 'org.user.ex',
        'org.user.im', 'org.user.vw', 'org.vert.cr', 'org.vert.dl', 'org.vert.ed', 'org.vert.vw', 'prc.accs.mg',
        'prc.accs.vw', 'prc.corp.mg', 'prc.corp.vw', 'prc.dbrk.mg', 'prc.dbrk.vw', 'prc.dlrc.mg', 'prc.dlrc.vw',
        'prc.exch.mg', 'prc.exch.vw', 'prc.hold.mg', 'prc.hold.vw', 'prc.inad.mg', 'prc.inad.vw', 'prc.inco.mg',
        'prc.inco.vw', 'prc.inpf.mg', 'prc.inpf.vw', 'prc.insr.mg', 'prc.insr.vw', 'prc.lylt.mg', 'prc.lylt.vw',
        'prc.rclc.vw', 'prc.reset.mg', 'prc.rsa.mg', 'prc.rsa.vw', 'prc.rtor.mg', 'prc.rtor.vw', 'prc.shld.mg',
        'prc.shld.vw', 'prc.tcs.mg', 'prc.tcs.vw', 'rto.gen.im', 'spr.req.cr', 'spr.req.dl', 'spr.req.ed', 'spr.req.vw',
        'sys.apid.vw', 'sys.audt.vw', 'utl.appr.ad', 'utl.appr.request', 'utl.appr.rp', 'utl.appr.vw',
        'utl.chat.moderate', 'utl.comm.call', 'utl.comm.recording_download', 'utl.comm.send', 'utl.comm.sms_raw',
        'utl.comm.vw', 'utl.docs.fldr', 'utl.docs.mg', 'utl.docs.upload', 'utl.docs.vw', 'utl.import.vw',
        'utl.noty.broadcast', 'utl.settings.mg', 'utl.settings.vw', 'utl.supp.ad', 'utl.supp.exec', 'utl.task.ad',
        'utl.task.cr', 'utl.task.vw', 'utl.tckt.cr', 'utl.tckt.desk', 'utl.tckt.rp', 'utl.tckt.vw', 'utl.tpl.activate',
        'utl.tpl.ed', 'utl.tpl.vw', 'veh.brnd.cr', 'veh.brnd.dl', 'veh.brnd.ed', 'veh.brnd.vw', 'veh.cmpr.vw',
        'veh.cont.ed', 'veh.cont.vw', 'veh.mdl.cr', 'veh.mdl.ed', 'veh.mdl.vw', 'veh.seg.cr', 'veh.seg.dl',
        'veh.seg.ed', 'veh.seg.vw', 'veh.var.cr', 'veh.var.dl', 'veh.var.ed', 'veh.var.vw'],
    'CRE' => ['prc.gen.prcl_vw', 'sls.enqr.vw', 'sls.enqr.hyperlocal_vw', 'sls.enqr.reference_vw', 'sls.enqr.virtual_vw', 'sls.enqr.wapp_vw', 'sls.enqr.unassigned_quick_vw', 'sls.enqr.assigned_quick_vw', 'sls.enqr.unassigned_long_vw', 'sls.enqr.assigned_long_vw', 'sls.quot.vw', 'sls.bkng.vw', 'sls.bkng.pend_vw', 'sls.trxn.vw', 'sls.trxn.pend_vw', 'sls.crm.fdbk_vw', 'sls.crm.vrfn_vw', 'sls.crm.vw', 'sls.exch.enq_vw', 'sls.exch.bkng_vw', 'sls.fin.enq_vw', 'sls.fin.bkng_vw', 'sls.fin.bkng_retail_vw', 'sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw', 'sls.clam.vw', 'waba.winb.mg'],
    'CRM' => ['prc.gen.prcl_vw', 'sls.enqr.vw', 'sls.enqr.hyperlocal_vw', 'sls.enqr.reference_vw', 'sls.enqr.virtual_vw', 'sls.enqr.wapp_vw', 'sls.enqr.unassigned_quick_vw', 'sls.enqr.assigned_quick_vw', 'sls.enqr.unassigned_long_vw', 'sls.enqr.assigned_long_vw', 'sls.quot.vw', 'sls.bkng.vw', 'sls.bkng.pend_vw', 'sls.trxn.vw', 'sls.trxn.pend_vw', 'sls.crm.fdbk_vw', 'sls.crm.vrfn_vw', 'sls.crm.vw', 'sls.exch.enq_vw', 'sls.exch.bkng_vw', 'sls.fin.enq_vw', 'sls.fin.bkng_vw', 'sls.fin.bkng_retail_vw', 'sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw', 'sls.clam.vw', 'waba.winb.mg'],
    'DEM' => [],
    'DGM' => ['prc.gen.prcl_vw', 'sls.enqr.vw', 'sls.enqr.hyperlocal_vw', 'sls.enqr.reference_vw', 'sls.enqr.virtual_vw', 'sls.enqr.wapp_vw', 'sls.enqr.unassigned_quick_vw', 'sls.enqr.assigned_quick_vw', 'sls.enqr.unassigned_long_vw', 'sls.enqr.assigned_long_vw', 'sls.quot.vw', 'sls.bkng.vw', 'sls.bkng.pend_vw', 'sls.trxn.vw', 'sls.trxn.pend_vw', 'sls.crm.fdbk_vw', 'sls.crm.vrfn_vw', 'sls.crm.vw', 'sls.exch.enq_vw', 'sls.exch.bkng_vw', 'sls.fin.enq_vw', 'sls.fin.bkng_vw', 'sls.fin.bkng_retail_vw', 'sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw', 'sls.clam.vw', 'imp.sales.vw', 'waba.winb.mg', 'waba.wdsh.vw'],
    'DRCT' => ['adm.fndn.vw', 'adm.veh.vw', 'adm.usr.vw', 'prc.gen.prcl_vw', 'sls.enqr.vw', 'sls.enqr.hyperlocal_vw', 'sls.enqr.reference_vw', 'sls.enqr.virtual_vw', 'sls.enqr.wapp_vw', 'sls.enqr.unassigned_quick_vw', 'sls.enqr.assigned_quick_vw', 'sls.enqr.unassigned_long_vw', 'sls.enqr.assigned_long_vw', 'sls.quot.vw', 'sls.bkng.vw', 'sls.bkng.pend_vw', 'sls.trxn.vw', 'sls.trxn.pend_vw', 'sls.crm.fdbk_vw', 'sls.crm.vrfn_vw', 'sls.crm.vw', 'sls.exch.enq_vw', 'sls.exch.bkng_vw', 'sls.fin.enq_vw', 'sls.fin.bkng_vw', 'sls.fin.bkng_retail_vw', 'sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw', 'sls.clam.vw', 'acc.mgr.rcpt_vw', 'acc.mgr.jv_vw', 'acc.cshr.sls_vw', 'acc.cshr.svc_vw', 'imp.admin.vw', 'imp.sales.vw', 'imp.service.vw', 'imp.spares.vw'],
    'GEN_MGR' => ['prc.gen.prcl_vw', 'sls.enqr.vw', 'sls.enqr.hyperlocal_vw', 'sls.enqr.reference_vw', 'sls.enqr.virtual_vw', 'sls.enqr.wapp_vw', 'sls.enqr.unassigned_quick_vw', 'sls.enqr.assigned_quick_vw', 'sls.enqr.unassigned_long_vw', 'sls.enqr.assigned_long_vw', 'sls.quot.vw', 'sls.bkng.vw', 'sls.bkng.pend_vw', 'sls.trxn.vw', 'sls.trxn.pend_vw', 'sls.crm.fdbk_vw', 'sls.crm.vrfn_vw', 'sls.crm.vw', 'sls.exch.enq_vw', 'sls.exch.bkng_vw', 'sls.fin.enq_vw', 'sls.fin.bkng_vw', 'sls.fin.bkng_retail_vw', 'sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw', 'sls.clam.vw', 'imp.sales.vw', 'waba.winb.mg', 'waba.wdsh.vw'],
    'HOST' => [],
    'HR_EXE' => [],
    'HR_MGR' => ['adm.fndn.vw', 'adm.usr.vw'],
    'SLS_CONS' => ['prc.gen.prcl_vw', 'sls.enqr.vw', 'sls.enqr.hyperlocal_vw', 'sls.enqr.reference_vw', 'sls.enqr.virtual_vw', 'sls.enqr.wapp_vw', 'sls.enqr.unassigned_quick_vw', 'sls.enqr.assigned_quick_vw', 'sls.enqr.unassigned_long_vw', 'sls.enqr.assigned_long_vw', 'sls.quot.vw', 'sls.bkng.vw', 'sls.bkng.pend_vw', 'sls.trxn.vw', 'sls.trxn.pend_vw', 'sls.crm.fdbk_vw', 'sls.crm.vrfn_vw', 'sls.crm.vw', 'sls.exch.enq_vw', 'sls.exch.bkng_vw', 'sls.fin.enq_vw', 'sls.fin.bkng_vw', 'sls.fin.bkng_retail_vw', 'sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw', 'sls.clam.vw', 'waba.winb.mg'],
    'SLS_CSH' => ['acc.cshr.sls_vw'],
    'SLS_MGR' => ['prc.gen.prcl_vw', 'sls.enqr.vw', 'sls.enqr.hyperlocal_vw', 'sls.enqr.reference_vw', 'sls.enqr.virtual_vw', 'sls.enqr.wapp_vw', 'sls.enqr.unassigned_quick_vw', 'sls.enqr.assigned_quick_vw', 'sls.enqr.unassigned_long_vw', 'sls.enqr.assigned_long_vw', 'sls.quot.vw', 'sls.bkng.vw', 'sls.bkng.pend_vw', 'sls.trxn.vw', 'sls.trxn.pend_vw', 'sls.crm.fdbk_vw', 'sls.crm.vrfn_vw', 'sls.crm.vw', 'sls.exch.enq_vw', 'sls.exch.bkng_vw', 'sls.fin.enq_vw', 'sls.fin.bkng_vw', 'sls.fin.bkng_retail_vw', 'sls.rfnd.bcnl_requested_vw', 'sls.rfnd.bcnl_refunded_vw', 'sls.rfnd.bcnl_rejected_vw', 'sls.clam.vw', 'waba.winb.mg', 'waba.wdsh.vw'],
    'SRV_CSH' => ['acc.cshr.svc_vw'],
    'UCAR_MGR' => ['prc.gen.prcl_vw', 'sls.exch.enq_vw', 'sls.exch.bkng_vw', 'acc.mgr.jv_vw'],
    'VFN_EXE' => ['prc.gen.prcl_vw', 'sls.fin.enq_vw', 'sls.fin.bkng_vw', 'sls.fin.bkng_retail_vw'],
    'VFN_MGR' => ['prc.gen.prcl_vw', 'sls.fin.enq_vw', 'sls.fin.bkng_vw', 'sls.fin.bkng_retail_vw'],
];
