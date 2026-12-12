<?php

/*
|--------------------------------------------------------------------------
| Admin menu definition (DEC-174, the only menu since DEC-178)
|--------------------------------------------------------------------------
| The one place a sidebar entry is declared. App\Services\IAM\Menu\MenuService reads it for the sidebar (shown to a user
| when they hold the entry's permission) and for the live menu tree in the designation / user forms. Since DEC-222 an
| entry names its menu permission (the owner's sheet), which also opens the page it links to.
|
| Nodes (in order):
|   ['head' => title, 'icon' => 'la-…', 'can' => …, 'children' => [...]]   a dropdown; its `can` gates everything below
|   ['link' => title, 'icon' => 'la-…', 'route' => name, 'params' => [...]] or 'url' => backpack path, or
|                     'soon' => true (the coming-soon page, feature = title); optional 'can', 'unless', 'badge'
|   ['separator' => title]   ['header' => title]   ['divider' => true]
|   any node: 'feature' => config key — the node (and all below it) exists only while that boolean config is on (DEC-345)
|   ['source' => 'pricing_masters' | 'price_lists']   links built at runtime; pricing_masters takes 'only' / 'except' => [master keys] (DEC-227)
|
| `can`: a permission code, or ['any' => [codes]]; absent = every signed-in user. `superadmin => true`: superadmin only. `unless`: shown only to a user WITHOUT
| that permission (the one-screen-or-the-other entries). `badge`: a key of MenuCountService::counts().
| The sidebar (menu_items.blade.php → admin.menu.sidebar) has no other source (DEC-178). An entry hidden on purpose stays
| here as a comment with its reason.
| DEC-222 (owner sheet latest_permissions.xlsx): every entry checks only its menu code from the sheet (folded into
| module.process.activity); that code also opens the screens it links to through config/access_or.php, while the pages'
| own view / action codes stay. A head has no gate of its own — it shows when one of its entries does. A `source` may
| carry the `can` its generated links use.
*/

return [
    ['head' => 'Admin', 'icon' => 'la-th', 'children' => [
        // Dashboard: every signed-in user; its cards follow their own permissions (DEC-151 #1)
        ['link' => 'Dashboard', 'icon' => 'la-home', 'url' => 'dashboard'],
        ['separator' => 'Configuration'],
        ['head' => 'Utilities', 'icon' => 'la-wrench', 'children' => [
            ['link' => 'Message templates', 'icon' => 'la-file-alt', 'route' => 'utils.templates.index', 'can' => 'adm.utl.vw'],
            ['link' => 'Settings', 'icon' => 'la-sliders-h', 'route' => 'utils.settings.index', 'can' => 'adm.utl.vw'],
            ['link' => 'Keyword Master', 'icon' => 'la-tag', 'url' => 'utils/keyword-master', 'can' => 'adm.utl.vw'],
            ['link' => 'Key Values', 'icon' => 'la-key', 'url' => 'utils/key-value', 'can' => 'adm.utl.vw'],
            // DEC-212: what used to change only by command / migration / code
            ['link' => 'Synonyms', 'icon' => 'la-exchange-alt', 'route' => 'utils.synonyms.index', 'can' => 'adm.utl.vw'],
            ['link' => 'Workbook headers', 'icon' => 'la-file-excel', 'route' => 'utils.workbook-headers.index', 'can' => 'adm.utl.vw'],
            ['link' => 'Form labels', 'icon' => 'la-font', 'route' => 'utils.form-labels.index', 'can' => 'adm.utl.vw'],
            ['link' => 'Audit log', 'icon' => 'la-history', 'route' => 'system.audit-log.index', 'can' => 'adm.utl.vw'],
            // DEC-192: whitelisted Artisan commands — superadmin only
            ['link' => 'House-keeping', 'icon' => 'la-broom', 'route' => 'system.house-keeping.index', 'superadmin' => true],
        ]],
        ['head' => 'Foundation', 'icon' => 'la-building', 'children' => [
            ['link' => 'Branch', 'icon' => 'la-code-branch', 'url' => 'org/branch', 'can' => 'adm.fndn.vw'],
            ['link' => 'Location', 'icon' => 'la-map-marker', 'url' => 'org/location', 'can' => 'adm.fndn.vw'],
            ['link' => 'Department', 'icon' => 'la-layer-group', 'url' => 'org/department', 'can' => 'adm.fndn.vw'],
            ['link' => 'Division', 'icon' => 'la-layer-group', 'url' => 'org/division', 'can' => 'adm.fndn.vw'],
            ['link' => 'Designation', 'icon' => 'la-id-badge', 'url' => 'org/designation', 'can' => 'adm.fndn.vw'],
            ['link' => 'Vertical', 'icon' => 'la-bars', 'url' => 'org/vertical', 'can' => 'adm.fndn.vw'],
        ]],
        ['head' => 'Vehicles Info', 'icon' => 'la-car', 'children' => [
            ['link' => 'Segment', 'icon' => 'la-th-large', 'url' => 'vehicle/segment', 'can' => 'adm.veh.vw'],
            ['link' => 'Sub Segment', 'icon' => 'la-list', 'url' => 'vehicle/sub-segment', 'can' => 'adm.veh.vw'],
            ['link' => 'Model List', 'icon' => 'la-cube', 'url' => 'vehicle/model', 'can' => 'adm.veh.vw'],
            ['link' => 'Variant List', 'icon' => 'la-clone', 'url' => 'vehicle/variant', 'can' => 'adm.veh.vw'],
            // DEC-233: vehicles to complete / switched off, with the Vehicle Info workbook and bulk edit
            ['link' => 'Incomplete Vehicles', 'icon' => 'la-exclamation-triangle', 'route' => 'vehicle.variant.status', 'params' => ['incomplete'], 'can' => 'adm.veh.vw'],
            ['link' => 'Inactive Vehicles', 'icon' => 'la-power-off', 'route' => 'vehicle.variant.status', 'params' => ['inactive'], 'can' => 'adm.veh.vw'],
            ['link' => 'Vehicle Content', 'icon' => 'la-images', 'route' => 'vehicle.content.index', 'can' => 'adm.veh.vw'],
            ['link' => 'Compare Vehicles', 'icon' => 'la-columns', 'route' => 'vehicle.compare', 'can' => 'adm.veh.vw'],
            // DEC-282 (owner 21-11): the pricing admin is the Price List group of Vehicles Info (the top-level Price List
            // head keeps the read-only lists); permission codes and route names unchanged
            ['head' => 'Price List', 'icon' => 'la-rupee-sign', 'children' => [
                // DEC-236: the step-by-step run (four master workbooks, revertable)
                ['link' => 'Run Price List', 'icon' => 'la-tasks', 'route' => 'pricing.workflow.run.index', 'can' => 'adm.prc.vw'],
                // DEC-283: hold / reopen each price list (a held list is not shown to non-managers)
                ['link' => 'Manage Price List', 'icon' => 'la-pause-circle', 'route' => 'pricing.hold.index', 'can' => 'prc.hold.vw'],
                ['link' => 'Price History', 'icon' => 'la-search-dollar', 'route' => 'pricing.lookup', 'can' => 'adm.prc.vw'],
                ['divider' => true],
                // DEC-227 / DEC-282: the masters in sub-menus, in the owner's order (`only` keeps its own order)
                ['head' => 'OEM Schemes', 'icon' => 'la-percent', 'children' => [
                    ['source' => 'pricing_masters', 'only' => ['discount-breakup', 'corporate', 'exchange', 'loyalty'], 'can' => 'adm.prc.vw'],
                ]],
                ['head' => 'RTO & Insurance', 'icon' => 'la-shield-alt', 'children' => [
                    ['source' => 'pricing_masters', 'only' => ['rto-rules', 'insurance-rules', 'insurance-companies', 'insurance-preferences', 'insurance-addons'], 'can' => 'adm.prc.vw'],
                ]],
                ['head' => 'Other Elements', 'icon' => 'la-puzzle-piece', 'children' => [
                    ['source' => 'pricing_masters', 'only' => ['rsa', 'shield', 'accessories', 'dealer-charges'], 'can' => 'adm.prc.vw'],
                ]],
                // a master added later and not placed above still shows (the head hides while it is empty)
                ['head' => 'Other masters', 'icon' => 'la-database', 'children' => [
                    ['source' => 'pricing_masters', 'except' => ['rsa', 'shield', 'dealer-charges', 'accessories', 'discount-breakup', 'exchange', 'loyalty', 'corporate',
                        'rto-rules', 'insurance-rules', 'insurance-companies', 'insurance-preferences', 'insurance-addons'], 'can' => 'adm.prc.vw'],
                ]],
                ['divider' => true],
                // DEC-227 #7: master changes wait for a manual recalculation — the page starts it and keeps the run log
                ['link' => 'Recalculate Price List', 'icon' => 'la-sync', 'route' => 'pricing.recalculation-log', 'can' => 'adm.prc.vw'],
                // TCS lives on Utilities → Settings → Pricing (DEC-091); holds there too and on Manage Price List (DEC-283)
            ]],
        ]],
        ['separator' => 'Users & Organization'],
        ['head' => 'Users Info', 'icon' => 'la-users', 'children' => [
            // DEC-286 (owner 21-11): Person Type — coming soon
            ['link' => 'Person Type', 'icon' => 'la-user-tag', 'soon' => true, 'can' => 'adm.usr.vw'],
            ['link' => 'Person', 'icon' => 'la-user-circle', 'url' => 'org/person', 'can' => 'adm.usr.vw'],
            ['link' => 'User', 'icon' => 'la-user', 'url' => 'org/user', 'can' => 'adm.usr.vw'],
            ['link' => 'Employee', 'icon' => 'la-id-card', 'url' => 'org/employee', 'can' => 'adm.usr.vw'],
        ]],
        ['separator' => 'Access Control'],
        ['head' => 'RBAC', 'icon' => 'la-lock', 'children' => [
            ['link' => 'Modules', 'icon' => 'la-cube', 'url' => 'iam/module', 'can' => 'adm.rbac.vw'],
            ['link' => 'Process', 'icon' => 'la-cogs', 'url' => 'iam/process', 'can' => 'adm.rbac.vw'],
            ['link' => 'Permission', 'icon' => 'la-key', 'url' => 'iam/permission', 'can' => 'adm.rbac.vw'],
            // DEC-179: which permissions open each admin route, changed without code — superadmin only
            ['link' => 'Access map', 'icon' => 'la-shield-alt', 'route' => 'iam.access-map.index', 'superadmin' => true],
        ]],
    ]],

    // Price List — read-only; the menu needs prc.gen.prcl_vw (DEC-222); the pages stay open to every signed-in user (DEC-081)
    ['head' => 'Price List', 'icon' => 'la-tags', 'can' => 'prc.gen.prcl_vw', 'children' => [
        // DEC-285 (owner 21-11): no "All price lists" entry — the landing page stays reachable by its URL
        ['source' => 'price_lists'],
    ]],

    ['head' => 'Sales', 'icon' => 'la-chart-line', 'children' => [
        ['separator' => 'Sales Configuration'],
        // DEC-359 (meeting 05-12, to-do 1.129): WhatsApp chats not linked to an enquiry yet, above Enquiries
        ['link' => 'WhatsApp Replies', 'icon' => 'la-whatsapp', 'route' => 'waba.inbox.index', 'params' => ['tab' => 'replies'], 'can' => 'waba.winb.mg'],
        ['head' => 'Enquiries', 'icon' => 'la-question-circle', 'children' => [
            ['link' => 'Add New Enquiry', 'icon' => 'la-plus-circle', 'url' => 'sales/enquiry/create', 'can' => 'sls.enqr.vw'],
            ['link' => 'Master Enquiry List', 'icon' => 'la-list', 'url' => 'sales/enquiry', 'can' => 'sls.enqr.vw', 'badge' => 'all'],
            ['link' => 'Xceler8 Fresh Enquiries', 'icon' => 'la-list', 'url' => 'sales/enquiry/xceler8', 'can' => 'sls.enqr.vw', 'badge' => 'xceler8'],
            ['link' => 'Hyperlocal Enquiries', 'icon' => 'la-map-marker', 'url' => 'sales/enquiry/hyperlocal', 'can' => 'sls.enqr.hyperlocal_vw', 'badge' => 'hyperlocal'],
            ['link' => 'Reference Enquiries', 'icon' => 'la-user-times', 'url' => 'sales/enquiry/reference', 'can' => 'sls.enqr.reference_vw', 'badge' => 'reference'],
            ['link' => 'Virtual Number Enquiries', 'icon' => 'la-user-times', 'url' => 'sales/enquiry/virtual-number', 'can' => 'sls.enqr.virtual_vw', 'badge' => 'virtual'],
            ['link' => 'WhatsApp Campaign Enquiries', 'icon' => 'la-user-times', 'url' => 'sales/enquiry/whatsapp-campaign', 'can' => 'sls.enqr.wapp_vw', 'badge' => 'whatsapp'],
            ['link' => 'Unassigned Quick Enquiries', 'icon' => 'la-user-times', 'url' => 'sales/enquiry/unassigned-quick', 'can' => 'sls.enqr.unassigned_quick_vw', 'badge' => 'unassigned_quick'],
            ['link' => 'Assigned Quick Enquiries', 'icon' => 'la-user-times', 'url' => 'sales/enquiry/assigned-quick', 'can' => 'sls.enqr.assigned_quick_vw', 'badge' => 'assigned_quick'],
            ['link' => 'Unassigned Long Enquiries', 'icon' => 'la-user-times', 'url' => 'sales/enquiry/unassigned-long', 'can' => 'sls.enqr.unassigned_long_vw', 'badge' => 'unassigned_long'],
            ['link' => 'Assigned Long Enquiries', 'icon' => 'la-user-times', 'url' => 'sales/enquiry/assigned-long', 'can' => 'sls.enqr.assigned_long_vw', 'badge' => 'assigned_long'],
            ['link' => 'Duplicate Enquiries', 'icon' => 'la-copy', 'url' => 'sales/enquiry/duplicate', 'can' => 'sls.enqr.vw', 'badge' => 'duplicate'],
            // 'Enquiry Filter' removed from the menu — owner sheet (DEC-210 / DEC-222); the screen stays at its URL
            ['link' => 'Campaign', 'icon' => 'la-list', 'url' => 'sales/campaign', 'can' => 'sls.enqr.vw', 'badge' => 'campaign'],
        ]],
        ['head' => 'Quotation', 'icon' => 'la-file-alt', 'children' => [
            ['link' => 'Quotation List', 'icon' => 'la-file-signature', 'url' => 'sales/quotation', 'can' => 'sls.quot.vw', 'badge' => 'quotation_all'],
            // Hidden for now: Approved Quotations — quotation approvals are not built (D-23, DEC-216; sheet DEC-222)
        ]],
        ['head' => 'Booking', 'icon' => 'la-book-open', 'children' => [
            ['link' => 'Xceler8 Booking List', 'icon' => 'la-list', 'url' => 'sales/booking', 'can' => 'sls.bkng.vw', 'badge' => 'booking_xceler8'],
            ['link' => 'Pending Payment Bookings', 'icon' => 'la-rupee-sign', 'url' => 'sales/booking/pending-payment', 'can' => 'sls.bkng.vw', 'badge' => 'booking_pending_pay'],
            ['link' => 'Nil Payment Bookings', 'icon' => 'la-receipt', 'route' => 'sales.booking.nil-payment', 'can' => 'sls.bkng.vw'],
            ['link' => 'Dummy Bookings', 'icon' => 'la-flask', 'route' => 'sales.booking.dummy', 'can' => 'sls.bkng.vw'],
            ['head' => 'Pending', 'icon' => 'la-clock', 'children' => [
                ['link' => 'Pending DMS Data', 'icon' => 'la-database', 'url' => 'sales/booking/pending-dms', 'can' => 'sls.bkng.pend_vw', 'badge' => 'booking_pending_dms'],
                ['link' => 'Pending in Xceler8', 'icon' => 'la-cloud-download-alt', 'route' => 'sales.enquiry.otf-bookings', 'can' => 'sls.bkng.pend_vw', 'badge' => 'booking_otf'],
                ['link' => 'Pending in DMS', 'icon' => 'la-cloud-upload-alt', 'route' => 'sales.enquiry.pending-in-dms', 'can' => 'sls.bkng.pend_vw', 'badge' => 'pending_in_dms'],
                // 'Sales Order (SO Number)' removed from the menu — owner sheet (DEC-202 / DEC-222)
            ]],
            ['link' => 'Erroneous Entries', 'icon' => 'la-exclamation-circle', 'url' => 'sales/booking/erroneous-bookings', 'can' => 'sls.bkng.vw'],
        ]],
        ['head' => 'Transactions', 'icon' => 'la-handshake', 'children' => [
            ['link' => 'Transaction List', 'icon' => 'la-list', 'url' => 'sales/booking/otf-form', 'can' => 'sls.trxn.vw', 'badge' => 'transaction_otf'],
            ['link' => 'Ready To Invoice', 'icon' => 'la-file-invoice-dollar', 'route' => 'sales.booking.ready-to-invoice', 'can' => 'sls.trxn.vw', 'badge' => 'ready_to_invoice'],
            ['head' => 'Pending', 'icon' => 'la-clock', 'children' => [
                // 'Incomplete VOTFs (@sales)' removed from the menu — owner sheet (DEC-222)
                ['link' => 'Payment', 'icon' => 'la-rupee-sign', 'url' => 'sales/booking/pending-payment', 'can' => 'sls.trxn.pend_vw', 'badge' => 'booking_pending_pay'],
                ['link' => 'Invoices', 'icon' => 'la-file-invoice', 'url' => 'sales/booking/pending-invoices', 'can' => 'sls.trxn.pend_vw', 'badge' => 'crm_pending_invoices'],
                ['link' => 'Insurance', 'icon' => 'la-shield-alt', 'url' => 'sales/booking/pending-insurance', 'can' => 'sls.trxn.pend_vw', 'badge' => 'crm_pending_insurance'],
                ['link' => 'RTO', 'icon' => 'la-truck', 'url' => 'sales/booking/pending-rto', 'can' => 'sls.trxn.pend_vw', 'badge' => 'crm_pending_rto'],
                ['link' => 'Registration Number', 'icon' => 'la-hashtag', 'url' => 'sales/booking/pending-registration', 'can' => 'sls.trxn.pend_vw', 'badge' => 'crm_pending_registration'],
                ['link' => 'Deliveries', 'icon' => 'la-truck', 'url' => 'sales/booking/pending-deliveries', 'can' => 'sls.trxn.pend_vw', 'badge' => 'crm_pending_deliveries'],
                ['link' => 'Financier Delivery Order', 'icon' => 'la-file-signature', 'url' => 'sales/booking/pending-do', 'can' => 'sls.trxn.pend_vw', 'badge' => 'crm_pending_do'],
            ]],
            // Hidden for now (owner sheet, DEC-222): RTO Agent Tracker, Brokerage, Erroneous Entries — coming soon, sls.trxn.vw
        ]],
        ['head' => 'CRM Sales', 'icon' => 'la-headset', 'children' => [
            ['head' => 'Feedback', 'icon' => 'la-comment-alt', 'children' => [
                // DEC-148 survey work-lists; New Booking keeps the Sales team build's screen (owner sheet, DEC-222)
                ['link' => 'New Enquiry', 'icon' => 'la-question-circle', 'route' => 'sales.feedback.index', 'params' => ['enquiry'], 'can' => 'sls.crm.fdbk_vw'],
                ['link' => 'New Test Drive', 'icon' => 'la-car', 'route' => 'sales.feedback.index', 'params' => ['test-drive'], 'can' => 'sls.crm.fdbk_vw'],
                ['link' => 'New Booking', 'icon' => 'la-book', 'route' => 'crm-sales.feedback.new-booking', 'can' => 'sls.crm.fdbk_vw', 'badge' => 'crm_feedback_new_booking'],
                ['link' => 'Cancelled Booking', 'icon' => 'la-times-circle', 'route' => 'sales.feedback.index', 'params' => ['cancelled-booking'], 'can' => 'sls.crm.fdbk_vw'],
                ['link' => 'New Vehicle Delivery', 'icon' => 'la-key', 'route' => 'sales.feedback.index', 'params' => ['vehicle-delivery'], 'can' => 'sls.crm.fdbk_vw'],
            ]],
            ['head' => 'Verifications', 'icon' => 'la-check-double', 'children' => [
                ['link' => 'Lost Enquiries', 'icon' => 'la-user-slash', 'url' => 'crm-sales/verifications/lost-enquiries', 'can' => 'sls.crm.vrfn_vw', 'badge' => 'lost'],
                // Hidden for now (owner sheet, DEC-222): Receipt Confirmation — coming soon, sls.crm.vrfn_vw
            ]],
            ['link' => 'Activations', 'icon' => 'la-toggle-on', 'soon' => true, 'can' => 'sls.crm.vw'],
            // Hidden for now (owner sheet, DEC-222), coming soon or kept at their URLs:
            // Alerts (Fup Comments Mismatch, Fup Date Mismatch, Wrongfully Lost Enquiries, Fake Test Drive, Purchase Type
            // Mismatch — sls.crm.alrt_vw); Concerns → Internal (sales.concerns.index enquiry / test-drive / cancelled-booking /
            // vehicle-delivery, Live Bookings — sls.crm.cncn_int_vw), Intello (5 lists — sls.crm.cncn_itlo_vw), Escalated
            // (sls.crm.cncn_vw); Outstanding Management (Bookings, Delivered Vehicles — sls.crm.outs_vw).
        ]],
        ['head' => 'Exchange', 'icon' => 'la-exchange-alt', 'children' => [
            ['head' => 'Enquiry Stage', 'icon' => 'la-question-circle', 'children' => [
                ['link' => 'Int in Exchange', 'icon' => 'la-check', 'url' => 'sales/enquiry/exchange/int-in-exchange', 'can' => 'sls.exch.enq_vw', 'badge' => 'exch_interest'],
                ['link' => 'Int in Scrappage', 'icon' => 'la-recycle', 'url' => 'sales/enquiry/exchange/int-in-scrappage', 'can' => 'sls.exch.enq_vw', 'badge' => 'exch_scrappage'],
                ['link' => 'Not Interested', 'icon' => 'la-thumbs-down', 'url' => 'sales/enquiry/exchange/not-interested', 'can' => 'sls.exch.enq_vw', 'badge' => 'exch_not_interested'],
            ]],
            ['head' => 'Booking Stage', 'icon' => 'la-book-open', 'children' => [
                ['link' => 'Int in Exchange', 'url' => 'sales/booking/exchange', 'can' => 'sls.exch.bkng_vw', 'badge' => 'bkng_exch_interest'],
                ['link' => 'Int in Scrappage', 'url' => 'sales/booking/scrappage', 'can' => 'sls.exch.bkng_vw', 'badge' => 'bkng_exch_scrappage'],
                ['link' => 'Not Interested', 'url' => 'sales/booking/exchange/not-interested', 'can' => 'sls.exch.bkng_vw', 'badge' => 'bkng_exch_not_interested'],
            ]],
        ]],
        ['head' => 'Finance', 'icon' => 'la-money-bill', 'children' => [
            ['head' => 'Enquiry Stage', 'icon' => 'la-question-circle', 'children' => [
                ['link' => 'Int in Finance', 'icon' => 'la-check', 'url' => 'sales/enquiry/finance/int-in-finance', 'can' => 'sls.fin.enq_vw', 'badge' => 'fin_interest'],
                ['link' => 'Not Interested', 'icon' => 'la-thumbs-down', 'url' => 'sales/enquiry/finance/not-interested', 'can' => 'sls.fin.enq_vw', 'badge' => 'fin_not_interested'],
            ]],
            ['head' => 'Booking Stage', 'icon' => 'la-book-open', 'children' => [
                ['link' => 'Int in Finance', 'url' => 'sales/booking/finance', 'can' => 'sls.fin.bkng_vw', 'badge' => 'bkng_fin_interest'],
                ['link' => 'Not Interested', 'url' => 'sales/booking/finance/not-interested', 'can' => 'sls.fin.bkng_vw', 'badge' => 'bkng_fin_not_interested'],
                ['link' => 'Retail', 'url' => 'sales/booking/finance/retail', 'can' => 'sls.fin.bkng_retail_vw', 'badge' => 'bkng_fin_retail'],
                ['link' => 'Payout', 'url' => 'sales/booking/finance/payout', 'can' => 'sls.fin.bkng_payout_vw', 'badge' => 'bkng_fin_payout'],
            ]],
        ]],
        ['head' => 'Refund', 'icon' => 'la-undo', 'children' => [
            ['head' => 'Booking Cancellation', 'icon' => 'la-book-open', 'children' => [
                ['link' => 'Requested Bookings', 'url' => 'sales/booking/refund/requested', 'can' => 'sls.rfnd.bcnl_requested_vw', 'badge' => 'refund_requested'],
                ['link' => 'Refunded Bookings', 'url' => 'sales/booking/refunded', 'can' => 'sls.rfnd.bcnl_refunded_vw', 'badge' => 'refund_refunded'],
                ['link' => 'Rejected Bookings', 'url' => 'sales/booking/rejected', 'can' => 'sls.rfnd.bcnl_rejected_vw', 'badge' => 'refund_rejected'],
            ]],
            // Hidden for now (owner sheet, DEC-222): Customer Reconciliation — Requested, Refunded, Rejected (coming soon;
            // sls.rfnd.crec_requested_vw / crec_refunded_vw / crec_rejected_vw)
        ]],
        ['head' => 'Claims', 'icon' => 'la-file-medical', 'children' => [
            // Hidden for now (owner sheet, DEC-222): Exchange, Welcome, Loyalty, CSD, Corporate, Oem Retail Support,
            // Oem Liquidation Support (coming soon; sls.clam.vw)
            ['link' => 'Erroneous Entries', 'icon' => 'la-exclamation-circle', 'soon' => true, 'can' => 'sls.clam.vw'],
        ]],
        // DEC-298 (owner 20-11): the imported OEM concerns — list + form per page
        ['head' => 'Concern', 'icon' => 'la-exclamation-triangle', 'children' => [
            ['link' => 'Pre Sales', 'icon' => 'la-user-clock', 'route' => 'sales.oem-concerns.pre', 'can' => 'sls.ocnc.pre_vw'],
            ['link' => 'Post Sales', 'icon' => 'la-user-check', 'route' => 'sales.oem-concerns.post', 'can' => 'sls.ocnc.post_vw'],
            ['link' => 'ITC', 'icon' => 'la-phone', 'route' => 'sales.oem-concerns.itc', 'can' => 'sls.ocnc.itc_vw'],
        ]],
        // Removed from the menu (owner sheet, DEC-222): Sales Cashier (Issue Receipt, Special Discount, RTO Charges, Erroneous
        // Entries — the special-discount / rto-charges screens stay at their URLs, sls.cash.vw) and Other → Fee Collection
        // → Registration (Add Fee, View List — coming soon).
        // Booking Reports removed (DEC-217, owner 24-10): to be built again from scratch.
    ]],

    // DEC-291: the WhatsApp (WABA) module — inbox, campaigns, templates, accounts (feature/waba)
    ['head' => 'WhatsApp', 'icon' => 'la-whatsapp', 'children' => [
        ['link' => 'Dashboard', 'icon' => 'la-chart-bar', 'route' => 'waba.dashboard.index', 'can' => 'waba.wdsh.vw'],   // DEC-291 phase 6
        ['link' => 'Inbox', 'icon' => 'la-inbox', 'route' => 'waba.inbox.index', 'can' => 'waba.winb.mg'],
        ['link' => 'Campaigns', 'icon' => 'la-bullhorn', 'route' => 'waba.campaigns.index', 'can' => 'waba.wcam.mg'],
        ['link' => 'Templates', 'icon' => 'la-file-alt', 'route' => 'waba.templates.index', 'can' => 'waba.wtpl.mg'],
        ['link' => 'Accounts', 'icon' => 'la-cog', 'route' => 'waba.accounts.index', 'can' => 'waba.wacc.mg'],
    ]],

    // DEC-139 … 145, merged DEC-345: GPS fleet — shown only while config('fleet.enabled') is on (off on production)
    ['head' => 'Fleet (GPS)', 'icon' => 'la-satellite-dish', 'feature' => 'fleet.enabled', 'children' => [
        ['link' => 'Fleet Vehicles', 'icon' => 'la-shuttle-van', 'route' => 'fleet.vehicle.index', 'can' => 'flt.fveh.vw'],
        ['link' => 'Live', 'icon' => 'la-map-marker', 'route' => 'fleet.live.index', 'can' => 'flt.live.vw'],
        ['link' => 'Test-drive trips', 'icon' => 'la-route', 'route' => 'fleet.trip.index', 'can' => ['any' => ['flt.trip.vw', 'flt.trip.run']]],
        ['link' => 'Staff vehicles', 'icon' => 'la-car-side', 'route' => 'fleet.staff.index', 'can' => ['any' => ['flt.staf.vw', 'flt.staf.run']]],
    ]],

    ['head' => 'Accounts', 'icon' => 'la-calculator', 'children' => [
        ['head' => 'Manager', 'icon' => 'la-user-tie', 'children' => [
            ['link' => 'Issue Receipt', 'icon' => 'la-receipt', 'url' => 'accounts/receipt', 'can' => 'acc.mgr.rcpt_vw'],
            ['link' => 'Journal Voucher', 'icon' => 'la-file-invoice', 'url' => 'accounts/journal-voucher', 'can' => 'acc.mgr.jv_vw'],
            // 'Cash Deposit Reconciliation' removed from the menu — owner sheet (DEC-222)
            // Hidden for now (owner sheet, DEC-222): Cash Collection Reconciliation, Cash Deposit Approval, SDR, RCR (coming
            // soon; acc.mgr.vw)
        ]],
        ['head' => 'Cashier', 'icon' => 'la-cash-register', 'children' => [
            ['head' => 'Sales', 'icon' => 'la-shopping-cart', 'children' => [
                ['link' => 'Issue Receipt', 'icon' => 'la-receipt', 'soon' => true, 'can' => 'acc.cshr.sls_vw'],
                // Hidden for now (owner sheet, DEC-222): SDR, RCR (coming soon; acc.cshr.sls_vw)
            ]],
            ['head' => 'Service', 'icon' => 'la-wrench', 'children' => [
                ['link' => 'Issue Receipt', 'icon' => 'la-receipt', 'soon' => true, 'can' => 'acc.cshr.svc_vw'],
            ]],
        ]],
        // Hidden for now (owner sheet, DEC-222): Executive → Cash Deposit Entry (coming soon; acc.exec.vw)
    ]],

    // DEC-300 (owner 21-11): the Service module — Concern (the Sarathi customer concerns, list + form)
    ['head' => 'Service', 'icon' => 'la-wrench', 'children' => [
        ['link' => 'Concern', 'icon' => 'la-exclamation-triangle', 'route' => 'service.concerns.index', 'can' => 'srv.scnc.vw'],
        ['link' => 'RO Wise Detail', 'icon' => 'la-tools', 'route' => 'service.ro-detail.index', 'can' => 'srv.rord.vw'],   // DEC-350
        ['link' => 'Labour Wise Detail', 'icon' => 'la-user-cog', 'route' => 'service.labour-detail.index', 'can' => 'srv.rord.vw'],   // DEC-352
        ['link' => 'Bill Wise Detail', 'icon' => 'la-file-invoice-dollar', 'route' => 'service.bill-detail.index', 'can' => 'srv.rord.vw'],   // DEC-352
        // DEC-367 (owner 08-12): the screens stay above; the claim reports (DEC-365) sit in one Reports section
        ['head' => 'Reports', 'icon' => 'la-chart-bar', 'children' => [
            ['link' => 'Claimed vs Unclaimed', 'icon' => 'la-balance-scale', 'route' => 'service.claim-summary.index', 'can' => 'srv.rord.vw'],
            ['link' => 'Claimed Unclaimed Lines', 'icon' => 'la-list', 'route' => 'service.claims.index', 'params' => ['list' => 'claimed-unclaimed'], 'can' => 'srv.rord.vw'],
            ['link' => 'Warranty Claim Detail', 'icon' => 'la-shield-alt', 'route' => 'service.claims.index', 'params' => ['list' => 'warranty'], 'can' => 'srv.rord.vw'],
            ['link' => 'FSC Claim Status', 'icon' => 'la-clipboard-check', 'route' => 'service.claims.index', 'params' => ['list' => 'fsc'], 'can' => 'srv.rord.vw'],
            ['link' => 'Claim Status', 'icon' => 'la-tasks', 'route' => 'service.claims.index', 'params' => ['list' => 'status'], 'can' => 'srv.rord.vw'],
        ]],
    ]],

    // Hidden for UAT: Spares — every operation fails (BUG-030 / 031 / 032 / 116); rebuilt in Track B (DEC-037).

    ['head' => 'Imports', 'icon' => 'la-download', 'children' => [
        ['separator' => 'Import Operations'],
        ['link' => 'Admin', 'icon' => 'la-user-tag', 'url' => 'imports/admin', 'can' => 'imp.admin.vw'],
        ['link' => 'Sales', 'icon' => 'la-shopping-cart', 'url' => 'imports/sales', 'can' => 'imp.sales.vw'],
        ['link' => 'Service', 'icon' => 'la-wrench', 'url' => 'imports/service', 'can' => 'imp.service.vw'],
        ['link' => 'Spares', 'icon' => 'la-tools', 'url' => 'imports/spares', 'can' => 'imp.spares.vw'],
    ]],
];
