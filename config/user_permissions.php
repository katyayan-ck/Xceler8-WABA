<?php

/*
|--------------------------------------------------------------------------
| Per-user permissions (DEC-335, amends DEC-218)
|--------------------------------------------------------------------------
| Rights a person holds on top of their designation (config/designation_permissions.php), by employee code. The ONLY
| source of per-user grants: `php artisan iam:apply-designation-permissions --apply` makes each person listed here hold
| exactly these codes as direct grants and removes the grants of anyone not listed. A code ending in `*` means every code
| of that prefix (`sls.enqr.*`). Add a person only with the owner's approval and a DEC.
*/

return [
    // DEC-327 (owner 27-11): Deepmala, Customer Experience Head — Sales; DEC-332: WhatsApp inbox and dashboard
    'BMPL-0772' => [
        'sls.enqr.*', 'sls.crm.*', 'sls.ocnc.*', 'sls.cncn.vw', 'sls.cncn.ed',
        'sls.exch.*', 'sls.fin.*', 'sls.rfnd.*', 'sls.clam.vw',
        'sls.cncd.im', 'imp.sales.vw', 'utl.import.vw',
        'waba.winb.mg', 'waba.wdsh.vw',
    ],
    // DEC-327 (owner 27-11): Tejesvi, Customer Experience Head — Service
    'BMPL-0774' => ['srv.scnc.vw', 'srv.scnc.ed', 'sls.scnd.im', 'imp.service.vw', 'utl.import.vw', 'srv.rord.vw'],   // DEC-350: + RO Wise Detail
    // DEC-336 (owner 28-11): BMPL-0220 (AST_ADM_MGR) — the pricing access held per user on live (28-11 copy), kept as is
    'BMPL-0220' => [
        'adm.prc.vw', 'adm.veh.vw', 'ins.gen.im', 'rto.gen.im',
        'prc.accs.mg', 'prc.accs.vw', 'prc.corp.mg', 'prc.corp.vw', 'prc.dbrk.mg', 'prc.dbrk.vw', 'prc.dlrc.mg', 'prc.dlrc.vw',
        'prc.exch.mg', 'prc.exch.vw', 'prc.gen.prcl_vw', 'prc.hold.mg', 'prc.hold.vw', 'prc.inad.mg', 'prc.inad.vw',
        'prc.inco.mg', 'prc.inco.vw', 'prc.inpf.mg', 'prc.inpf.vw', 'prc.insr.mg', 'prc.insr.vw', 'prc.lylt.mg', 'prc.lylt.vw',
        'prc.reset.mg', 'prc.rsa.mg', 'prc.rsa.vw', 'prc.rtor.mg', 'prc.rtor.vw', 'prc.shld.mg', 'prc.shld.vw',
        'prc.tcs.mg', 'prc.tcs.vw', 'prc.wkfl.mg', 'prc.wkfl.vw',
        'veh.mdl.ed', 'veh.mdl.vw', 'veh.seg.ed', 'veh.seg.vw', 'veh.var.ed', 'veh.var.vw',
    ],
];
