<?php

/*
| DEC-226 (owner 30-10): the everyday rights every signed-in user holds, whatever their designation — My Docs, My tasks,
| My tickets and raising / following approvals. The Gate `before` hook in AppServiceProvider grants these after the
| superadmin bypass, the access map and a per-user denial (a denial still wins). They are not stored on any designation,
| so `config/designation_permissions.php` (DEC-218 / DEC-222) and a designation reset never take them away.
|
| Not here on purpose: approving (decided by the request's approval levels, ApprovalService::counter — NO_AUTHORITY),
| `utl.appr.ad` / `utl.appr.rp` (rules, power sheet, reports), `utl.docs.mg` / `utl.docs.fldr`, `utl.task.ad`,
| `utl.tckt.desk` / `utl.tckt.rp`.
*/

return [
    'utl.docs.vw',
    'utl.docs.upload',
    'utl.task.vw',
    'utl.task.cr',
    'utl.tckt.vw',
    'utl.tckt.cr',
    'utl.appr.vw',
    'utl.appr.request',
];
