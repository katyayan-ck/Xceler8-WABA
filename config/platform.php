<?php

use App\Models\Admin\Person;
use App\Models\Approval\ApprovalRequest;
use App\Models\Comms\CommCall;
use App\Models\Comms\CommTemplate;
use App\Models\CRM\CrmFeedback;
use App\Models\CRM\Enquiry;
use App\Models\CRM\OtfBooking;
use App\Models\CRM\Quotation;
use App\Models\Module\Booking\Booking;
use App\Models\Utilities\CommHistory\CommMaster;
use App\Models\Utilities\Docs\DocFolder;
use App\Models\Utilities\Docs\DocGroup;
use App\Models\Utilities\Docs\Document;
use App\Models\Utilities\Task\Task;
use App\Models\Utilities\Ticket\Ticket;
use App\Models\Vehicle\Pricing\ImportSession;
use App\Models\Vehicle\Variant;
use App\Models\Waba\WabaConversation;

/*
|--------------------------------------------------------------------------
| Platform utilities (FRS v1.1, DEC-061..065)
|--------------------------------------------------------------------------
| Entity types are stable codes (Chat / Notify ref_type / Docs / Task ref). Each maps to a model
| class, an admin deep link and the permission that lets a user see the record (a model may refine it
| with `chatCanView(int $userId)`). Adding a type is a row here — no code change in the utilities.
*/

return [

    /* Dev-only UI kit at /admin/dev/ui (DEC-067): on for local environments unless XL_DEV_UI_KIT says otherwise. */
    'dev_ui_kit' => (bool) env('XL_DEV_UI_KIT', env('APP_ENV') === 'local'),

    /* User-menu links to the developer guides (Laradocs, /docs) and the API docs (l5-swagger,
       /api/v1/documentation) — owner 05-10: shown in dev mode (local unless XL_DEV_DOCS says otherwise). The pages
       themselves keep their own access (admin sign-in; API docs also sys.apid.vw outside local). */
    'dev_docs' => (bool) env('XL_DEV_DOCS', env('APP_ENV') === 'local'),

    // To-do 1.11: pinned front-end libraries loaded per view, in one place (<x-ui.ag-grid-script /> …)
    'cdn' => [
        'ag_grid' => 'https://cdn.jsdelivr.net/npm/ag-grid-community@36.2.0/dist/ag-grid-community.min.js',
        // DEC-141 (owner approved 11-10): the fleet live map
        'leaflet_js' => 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js',
        'leaflet_css' => 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css',
    ],

    'entities' => [
        'QUOTE' => ['model' => Quotation::class, 'url' => 'sales/quotation/{id}/edit', 'label' => 'Quotation', 'permission' => 'sls.quot.vw'],
        'OTF' => ['model' => OtfBooking::class, 'url' => 'sales/enquiry/otf-bookings/{id}/show', 'label' => 'OTF', 'permission' => 'sls.enqr.vw'],   // DEC-319
        'ENQUIRY' => ['model' => Enquiry::class, 'url' => 'sales/enquiry/{id}/edit', 'label' => 'Enquiry', 'permission' => 'sls.enqr.vw'],
        'CONCERN' => ['model' => CrmFeedback::class, 'url' => 'crm-sales/concerns/{id}', 'label' => 'Concern', 'permission' => 'sls.cncn.vw'],   // DEC-163
        'BOOKING' => ['model' => Booking::class, 'url' => 'sales/booking/{id}/show', 'label' => 'Booking', 'permission' => 'sls.bkng.vw'],
        'TASK' => ['model' => Task::class, 'url' => 'utils/tasks/{id}', 'label' => 'Task', 'permission' => 'utl.task.vw'],
        'TICKET' => ['model' => Ticket::class, 'url' => 'utils/tickets/{id}', 'label' => 'Ticket', 'permission' => 'utl.tckt.vw'],
        'APPROVAL' => ['model' => ApprovalRequest::class, 'url' => 'utils/approvals/{id}', 'label' => 'Approval', 'permission' => 'utl.appr.vw'],
        // DEC-225: deep links open My Docs (the old `utils/docs/{id}` had no page) — a file's details, a folder, a pack
        'DOC' => ['model' => Document::class, 'url' => 'utils/docs#doc={id}', 'label' => 'Document', 'permission' => 'utl.docs.vw'],
        'DOC_FOLDER' => ['model' => DocFolder::class, 'url' => 'utils/docs#folder={id}', 'label' => 'Folder', 'permission' => 'utl.docs.vw'],
        'DOC_PACK' => ['model' => DocGroup::class, 'url' => 'utils/docs#pack={id}', 'label' => 'Pack', 'permission' => 'utl.docs.vw'],
        'VEHICLE' => ['model' => Variant::class, 'url' => 'vehicle/variant/{id}/edit', 'label' => 'Vehicle', 'permission' => 'veh.var.vw'],
        // DEC-291: a WhatsApp chat — its internal notes and @mentions (the inbox opens on it)
        'WA_CHAT' => ['model' => WabaConversation::class, 'url' => 'waba/inbox?c={id}', 'label' => 'WhatsApp chat', 'permission' => 'waba.winb.mg'],
        'PERSON' => ['model' => Person::class, 'url' => 'org/person/{id}/edit', 'label' => 'Person', 'permission' => 'org.prsn.vw'],
        'PRICING' => ['model' => ImportSession::class, 'url' => 'pricing/workflow', 'label' => 'Price list session', 'permission' => 'prc.wkfl.vw'],
        'TEMPLATE' => ['model' => CommTemplate::class, 'url' => 'utils/templates/{id}', 'label' => 'Template', 'permission' => 'utl.tpl.vw'],
        'CALL' => ['model' => CommCall::class, 'url' => 'utils/calls?call={id}', 'label' => 'Call', 'permission' => 'utl.comm.vw'],
        'CHAT' => ['model' => CommMaster::class, 'url' => null, 'label' => 'Conversation'],
        'SYSTEM' => ['model' => null, 'url' => null, 'label' => 'System'],
    ],

    'notify' => [
        // FRS kinds: N = notification, A = alert, M = message
        'kinds' => ['N', 'A', 'M'],
        'channels' => ['INAPP', 'FCM', 'EMAIL', 'SMS', 'WHATSAPP'],
        'default_channels' => ['INAPP', 'FCM'],
    ],

    'chat' => [
        'actions_keyword' => 'ENTITY_ACTIONS',
    ],

    // F1 help articles (DEC-094, W16b): Markdown with front matter, one per screen; see HelpService.
    'help' => [
        'path' => resource_path('help'),
    ],

    'docs' => [
        'kinds' => ['IMAGE', 'DOCUMENT', 'INFORMATION'],
        'collections' => ['docs', 'kyc', 'quote-pdf', 'thread-docs', 'wa-inbound', 'call-recordings'],
        'disk' => 'public',
        'cart_group' => '_temp',
    ],

    // Settings defaults (seed pack; the admin screen shows them, `Settings::get()` falls back to them)
    'settings' => [
        'brand.name' => ['value' => 'BMPL', 'type' => 'string', 'label' => 'Brand name'],
        // DEC-166: who appears in every Sales Consultant dropdown (X8 Assigned SC, X8 SC, FSC) — designation codes
        'sales.consultant_designations' => ['value' => 'SLS_CONS', 'type' => 'string', 'label' => 'Sales consultant designations (codes, comma-separated)'],
        // DEC-168: the fixed booking amount on Add Booking (Receipt / Used Car); 0 = the field stays editable
        'sales.booking_amount_default' => ['value' => 0, 'type' => 'int', 'label' => 'Booking amount (fixed on Add Booking except field collection; 0 = editable)'],
        'chat.edit_window_minutes' => ['value' => 15, 'type' => 'int', 'label' => 'Remark edit window (minutes)'],
        'docs.max_upload_kb' => ['value' => 10240, 'type' => 'int', 'label' => 'Max upload size (KB)'],
        'docs.allowed_mimes' => ['value' => 'jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,csv,txt,mp3,mp4,wav', 'type' => 'string', 'label' => 'Allowed file types'],
        'docs.purge_after_days' => ['value' => 30, 'type' => 'int', 'label' => 'Purge deleted documents after (days)'],
        // DEC-224: My Docs — folder depth and the expiry warning stages (days before; the widest one marks a file "due")
        'docs.folder_max_depth' => ['value' => 8, 'type' => 'int', 'label' => 'My Docs: deepest folder level'],
        'docs.expiry_alert_days' => ['value' => '30,15,7,1,0', 'type' => 'string', 'label' => 'My Docs: warn this many days before a document expires (comma-separated)'],
        // Support requests (DEC-094, W16e)
        'help.usage_retention_days' => ['value' => 180, 'type' => 'int', 'label' => 'Help: keep the help-usage log for (days)'],
        'support.pane_requests' => ['value' => true, 'type' => 'bool', 'label' => 'Support requests: "Still need help?" in the F1 help pane opens a ticket with diagnostics (off: users raise tickets from My Account → My support tickets)'],
        'support.bundle_retention_days' => ['value' => 90, 'type' => 'int', 'label' => 'Support requests: delete the diagnostic zip after (days)'],
        // DEC-114 (to-do 3.6 O5): hourly health alerts — off until the owner switches them on
        'monitor.alerts_enabled' => ['value' => false, 'type' => 'bool', 'label' => 'Monitoring: send hourly health alerts (failed jobs, queue backlog, low disk, log errors)'],
        'monitor.alert_permission' => ['value' => 'utl.supp.ad', 'type' => 'string', 'label' => 'Monitoring: alerts go to active users holding this permission'],
        'monitor.disk_free_min_pct' => ['value' => 10, 'type' => 'int', 'label' => 'Monitoring: alert when free disk falls below (%)'],
        'monitor.queue_max_wait_minutes' => ['value' => 30, 'type' => 'int', 'label' => 'Monitoring: alert when the oldest queued job has waited longer than (minutes)'],
        'monitor.errors_per_hour_max' => ['value' => 20, 'type' => 'int', 'label' => 'Monitoring: alert when more errors than this are logged in an hour'],
        'support.max_screenshot_kb' => ['value' => 4096, 'type' => 'int', 'label' => 'Support requests: largest screenshot accepted (KB)'],
        'notify.quiet_hours' => ['value' => '', 'type' => 'string', 'label' => 'Quiet hours (HH:MM-HH:MM, blank = none)'],
        'notify.business_enabled' => ['value' => true, 'type' => 'bool', 'label' => 'Business notifications in the bell: enquiry, booking, receipts, pricing, imports, people (DEC-214)'],
        'sla.ticket.p1_hours' => ['value' => 4, 'type' => 'int', 'label' => 'Ticket SLA P1 (hours)'],
        'sla.ticket.p2_hours' => ['value' => 8, 'type' => 'int', 'label' => 'Ticket SLA P2 (hours)'],
        'sla.ticket.p3_hours' => ['value' => 24, 'type' => 'int', 'label' => 'Ticket SLA P3 (hours)'],
        'sla.ticket.p4_hours' => ['value' => 72, 'type' => 'int', 'label' => 'Ticket SLA P4 (hours)'],
        'ticket.autoclose_days' => ['value' => 3, 'type' => 'int', 'label' => 'Ticket auto-close after resolved (days)'],
        'ticket.autoclose_enabled' => ['value' => true, 'type' => 'bool', 'label' => 'Auto-close resolved tickets'],
        // DEC-071 user data scoping
        'scope.enabled' => ['value' => true, 'type' => 'bool', 'label' => 'Filter data by each user\'s scope (branch / location / department / division / vertical / vehicle)'],
        'scope.unassigned_rows' => ['value' => 'visible', 'type' => 'string', 'label' => 'Rows without a scope code: visible or hidden'],
        'approval.auto_accept_own_power' => ['value' => true, 'type' => 'bool', 'label' => 'Auto-accept asks within own power'],
        'mail.driver' => ['value' => 'laravel', 'type' => 'string', 'label' => 'Email driver (laravel|log)'],
        'mail.identities' => ['value' => ['default' => null], 'type' => 'json', 'label' => 'Email sender identities (alias => address)'],
        'sms.driver' => ['value' => 'sandbox', 'type' => 'string', 'label' => 'SMS driver'],
        'sms.failover_driver' => ['value' => '', 'type' => 'string', 'label' => 'SMS failover driver'],
        'sms.otp_ttl_seconds' => ['value' => 300, 'type' => 'int', 'label' => 'OTP validity (seconds)'],
        'sms.otp_max_per_15min' => ['value' => 3, 'type' => 'int', 'label' => 'OTP sends per 15 minutes'],
        // DEC-292: WhatsApp sends through the WABA module (accounts on WhatsApp → Accounts); facade defaults below
        'whatsapp.default_account' => ['value' => '', 'type' => 'string', 'label' => 'WhatsApp account for system messages (code, e.g. WA0001; blank = first active)'],
        'whatsapp.send_per_minute' => ['value' => 250, 'type' => 'int', 'label' => 'WhatsApp campaign messages per minute, per account (MOM: 200–300)'],
        'whatsapp.spoof' => ['value' => 'auto', 'type' => 'string', 'label' => 'WhatsApp spoof: auto (sandbox until the account / template is ready), on (always), off (DEC-293)'],
        'whatsapp.notify_template' => ['value' => 'notify_generic', 'type' => 'string', 'label' => 'WhatsApp template for notifications (approved WABA template name)'],
        // DEC-358 (to-do 1.128): the first-message template offered by default in the record chat window
        'whatsapp.first_templates' => ['value' => ['*' => ''], 'type' => 'json', 'label' => 'WhatsApp first-message template by screen / segment: keys ENQUIRY.PV, PV, ENQUIRY or * → approved template name or code (most specific wins)'],
        // DEC-369 (to-do 1.133): only an "Interested" reply opens a campaign enquiry; the texts are the button master
        'whatsapp.interested_only' => ['value' => true, 'type' => 'bool', 'label' => 'WhatsApp campaign replies: only an "Interested" reply opens an enquiry (others wait on the Replies tab)'],
        'whatsapp.interested_replies' => ['value' => ['Interested'], 'type' => 'json', 'label' => 'WhatsApp "Interested" replies: button texts (or typed words) that open a campaign enquiry, e.g. ["Interested", "I am interested"]'],
        // DEC-370 (to-do 1.134): customer event messages, each off until Meta approves its template and the owner switches it on
        'whatsapp.event_messages' => ['value' => ['BOOKING_CONFIRMATION' => ['on' => false, 'template' => ''], 'VEHICLE_RECEIVED' => ['on' => false, 'template' => ''], 'RC_INFORMATION' => ['on' => false, 'template' => ''], 'DELIVERY_CONGRATS' => ['on' => false, 'template' => '']], 'type' => 'json', 'label' => 'WhatsApp event messages to the customer: per event {"on": true/false, "template": approved template name} — BOOKING_CONFIRMATION, VEHICLE_RECEIVED, RC_INFORMATION, DELIVERY_CONGRATS'],
        'telephony.driver' => ['value' => 'sandbox', 'type' => 'string', 'label' => 'Telephony driver'],
        'telephony.mask' => ['value' => true, 'type' => 'bool', 'label' => 'Mask customer numbers'],
        'telephony.recording_grace_minutes' => ['value' => 30, 'type' => 'int', 'label' => 'Recording grace period (minutes)'],
        'comms.promo_window' => ['value' => '10:00-18:00', 'type' => 'string', 'label' => 'Promotional send window'],
        'comms.webhook_secret' => ['value' => '', 'type' => 'encrypted', 'label' => 'Comms webhook signing secret'],
        // Fleet / GPS (DEC-137, DEC-140)
        'fleet.gps.webhook_secret' => ['value' => '', 'type' => 'encrypted', 'label' => 'GPS webhook signing secret (HMAC-SHA256 of the body, header X-Signature)'],
        'fleet.gps.offline_minutes' => ['value' => 10, 'type' => 'int', 'label' => 'GPS device counts as offline after this many minutes without data'],
        'fleet.odometer_tolerance_km' => ['value' => 5, 'type' => 'int', 'label' => 'Allowed difference between an entered odometer and the GPS reading (km)'],
        // DEC-141: live map, retention, sandbox, generic GPS driver
        'fleet.gps.live_refresh_seconds' => ['value' => 30, 'type' => 'int', 'label' => 'Fleet live screen refreshes every (seconds)'],
        'fleet.gps.track_minutes' => ['value' => 30, 'type' => 'int', 'label' => 'Track drawn on the live map (last minutes)'],
        'fleet.gps.retention_days' => ['value' => 365, 'type' => 'int', 'label' => 'Keep GPS positions for (days)'],
        'fleet.gps.sandbox_enabled' => ['value' => false, 'type' => 'bool', 'label' => 'Sandbox GPS devices move (demo only; off unless turned on, DEC-345)'],
        'fleet.gps.generic.mode' => ['value' => 'webhook', 'type' => 'string', 'label' => 'Generic GPS driver: webhook or pull'],
        'fleet.gps.generic.base_url' => ['value' => '', 'type' => 'string', 'label' => 'Generic GPS driver: API base URL'],
        'fleet.gps.generic.latest_path' => ['value' => '/devices/{device_id}/latest', 'type' => 'string', 'label' => 'Generic GPS driver: latest-position path ({device_id})'],
        'fleet.gps.generic.auth_header' => ['value' => 'Authorization', 'type' => 'string', 'label' => 'Generic GPS driver: auth header'],
        'fleet.gps.generic.auth_prefix' => ['value' => 'Bearer', 'type' => 'string', 'label' => 'Generic GPS driver: auth value prefix'],
        'fleet.gps.generic.token' => ['value' => '', 'type' => 'encrypted', 'label' => 'Generic GPS driver: API token'],
        'fleet.gps.generic.list_path' => ['value' => 'readings', 'type' => 'string', 'label' => 'Generic GPS driver: list of readings in a body (dot path; blank = one reading)'],
        'fleet.gps.generic.field_map' => ['value' => [], 'type' => 'json', 'label' => 'Generic GPS driver: field map (platform field => dot path)'],
        'fleet.gps.generic.speed_factor' => ['value' => '1', 'type' => 'string', 'label' => 'Generic GPS driver: speed factor (3.6 when the service sends m/s)'],
        'mail.redirect_to' => ['value' => '', 'type' => 'string', 'label' => 'Redirect every email to (dev safety; blank = off)'],
        'mail.allowed_from' => ['value' => '', 'type' => 'string', 'label' => 'Extra allowed From addresses (comma separated)'],
        'sms.dlt_required' => ['value' => true, 'type' => 'bool', 'label' => 'Require DLT mapping for transactional SMS'],
        'sms.default_header' => ['value' => 'BMPLTX', 'type' => 'string', 'label' => 'Default SMS sender header'],
        'comms.max_attempts' => ['value' => 3, 'type' => 'int', 'label' => 'Send attempts before an outbox row fails'],
        'templates.strict_locale' => ['value' => false, 'type' => 'bool', 'label' => 'Fail when a template locale is missing'],
        // vehicle pricing — Calculate & Publish (DEC-080)
        'pricing.insurance.od_discount_pct' => ['value' => 30, 'type' => 'int', 'label' => 'Insurance OD discount (%)'],
        'pricing.insurance.gst_pct' => ['value' => 18, 'type' => 'int', 'label' => 'Insurance GST on OD, TP and add-ons (%)'],
        'pricing.insurance.goods_tp_gst_pct' => ['value' => 12, 'type' => 'int', 'label' => 'Insurance GST on Goods TP (%)'],
        'pricing.rto.round_up_to' => ['value' => 1000, 'type' => 'int', 'label' => 'RTO tax base rounded up to (₹)'],
        // DEC-236: a variant is one price point — Detect / price import group colours by model code + price; switched on at
        // go-live AFTER `vehicles:merge-variants --apply` (off = one row per colour, as before)
        'pricing.variant_price_points' => ['value' => false, 'type' => 'bool', 'label' => 'One variant per price point (colours grouped on Detect and price import)'],
        'pricing.dealer_charges.include_cod' => ['value' => false,   // owner 18-10 (DEC-183): COD is a quotation choice, out of the standard total
            'type' => 'bool', 'label' => 'Add COD charges to the default on-road price (takes effect at the next Calculate & Publish)'],
        'pricing.rto.cod_rebate_private_pct' => ['value' => 15, 'type' => 'int', 'label' => 'COD road-tax rebate — Private non-BH (% of RTO tax)'],
        // BUG-307: each discount's accounting type on the quotation (INV_OE / INV = on the invoice, CN1 / CN2 = credit note)
        'pricing.discount_type.consumer' => ['value' => 'INV_OE', 'type' => 'string', 'label' => 'Quotation accounting type — Consumer scheme (INV_OE / INV / INV_D / CN1 / CN2)'],
        'pricing.discount_type.cash' => ['value' => 'CN1', 'type' => 'string', 'label' => 'Quotation accounting type — Cash (dealer) scheme (INV_OE / INV / INV_D / CN1 / CN2)'],
        'pricing.discount_type.accessory' => ['value' => 'INV_OE', 'type' => 'string', 'label' => 'Quotation accounting type — Accessory scheme (INV_OE / INV / INV_D / CN1 / CN2)'],
        'pricing.discount_type.shield' => ['value' => 'CN1', 'type' => 'string', 'label' => 'Quotation accounting type — Shield scheme (INV_OE / INV / INV_D / CN1 / CN2)'],
        'pricing.discount_type.rsa' => ['value' => 'CN1', 'type' => 'string', 'label' => 'Quotation accounting type — RSA (other cash) discount (INV_OE / INV / INV_D / CN1 / CN2)'],
        'pricing.discount_type.corporate' => ['value' => 'INV', 'type' => 'string', 'label' => 'Quotation accounting type — Corporate discount (INV_OE / INV / INV_D / CN1 / CN2)'],
        'pricing.discount_type.exchange' => ['value' => 'CN2', 'type' => 'string', 'label' => 'Quotation accounting type — Exchange bonus (INV_OE / INV / INV_D / CN1 / CN2)'],
        'pricing.discount_type.loyalty' => ['value' => 'CN2', 'type' => 'string', 'label' => 'Quotation accounting type — Loyalty bonus (INV_OE / INV / INV_D / CN1 / CN2)'],
        'pricing.rto.cod_rebate_goods_pct' => ['value' => 10, 'type' => 'int', 'label' => 'COD road-tax rebate — Goods non-BH (% of RTO tax)'],
        // DEC-200 (owner 19-10): the designation tree (designation × department × division) is an optional feature, chosen
        // once at the initial setup; off — nothing reads `xlr8_admin_desig_dept_tree` while it is off
        'org.designation_tree' => ['value' => false, 'type' => 'bool', 'label' => 'Designation tree (designation × department × division) — chosen once at the initial setup; not in use'],
        'account.can_change_display_name' => ['value' => true, 'type' => 'bool', 'label' => 'Users can change their own display name (My Account)'],
        'account.can_change_photo' => ['value' => true, 'type' => 'bool', 'label' => 'Users can change their own profile photo'],
        'account.can_change_password' => ['value' => true, 'type' => 'bool', 'label' => 'Users can change their own password'],
        'account.password_min_length' => ['value' => 8, 'type' => 'int', 'label' => 'Minimum password length (8 or more)'],
        'account.password_require_mixed_case' => ['value' => false, 'type' => 'bool', 'label' => 'Passwords need upper- and lower-case letters'],
        'account.password_require_symbols' => ['value' => false, 'type' => 'bool', 'label' => 'Passwords need a symbol'],
        'account.password_expiry_days' => ['value' => 0, 'type' => 'int', 'label' => 'Passwords expire after this many days (0 = never); the user must then choose a new one'],
        'account.password_history_count' => ['value' => 0, 'type' => 'int', 'label' => 'A new password may not repeat any of the last this-many passwords (0 = no check)'],
        'account.force_change_after_admin_reset' => ['value' => false, 'type' => 'bool', 'label' => 'Users must choose their own password after an administrator creates the account or resets its password (S5)'],
        'security.idle_logout_minutes' => ['value' => 0, 'type' => 'int', 'label' => 'Sign out after this many minutes of inactivity (0 = off); a warning shows first'],
        'security.idle_lock_minutes' => ['value' => 0, 'type' => 'int', 'label' => 'Lock the screen after this many minutes of inactivity (0 = off); unlock with the password'],
        'security.idle_warning_seconds' => ['value' => 60, 'type' => 'int', 'label' => 'Warning shown this many seconds before the automatic sign-out'],
        'security.screen_lock_enabled' => ['value' => true, 'type' => 'bool', 'label' => 'Show "Lock screen" in the user menu'],
        // DEC-117: "Login As" for superadmins
        'security.impersonation_enabled' => ['value' => true, 'type' => 'bool', 'label' => '"Login as": superadmins may work as another user (audited; the user is notified)'],
        'security.impersonation_minutes' => ['value' => 30, 'type' => 'int', 'label' => '"Login as": the switch ends after this many minutes'],
        // DEC-216 / D-08 (owner 24-10 "enforce"): enforced by default; `report` stays available for a trial of a policy change
        'security.csp_mode' => ['value' => 'enforce', 'type' => 'string', 'label' => 'Content Security Policy: off | report (log violations only) | enforce'],
        'security.unlock_max_attempts' => ['value' => 5, 'type' => 'int', 'label' => 'Wrong unlock passwords before the session is signed out'],
        // N4 (DEC-095 #28): sign-in limits as settings — defaults are the values the code used before
        'security.admin_login_max_attempts' => ['value' => 5, 'type' => 'int', 'label' => 'Admin sign-in: wrong passwords before the login is locked'],
        'security.admin_login_lock_minutes' => ['value' => 1, 'type' => 'int', 'label' => 'Admin sign-in: lock length after too many wrong passwords (minutes)'],
        'security.admin_account_lock_attempts' => ['value' => 10, 'type' => 'int', 'label' => 'Admin sign-in: wrong passwords in a row that lock the account until an admin unlocks it on Org → Users (0 = off; DEC-100)'],
        'security.app_otp_expiry_minutes' => ['value' => 10, 'type' => 'int', 'label' => 'Mobile app: OTP valid for (minutes)'],
        'security.app_otp_max_requests' => ['value' => 5, 'type' => 'int', 'label' => 'Mobile app: OTP requests allowed per window'],
        'security.app_otp_request_window_minutes' => ['value' => 15, 'type' => 'int', 'label' => 'Mobile app: OTP request window (minutes)'],
        'security.app_otp_max_attempts' => ['value' => 5, 'type' => 'int', 'label' => 'Mobile app: wrong OTPs before the account is locked'],
        'security.app_otp_attempt_window_minutes' => ['value' => 15, 'type' => 'int', 'label' => 'Mobile app: wrong-OTP counting window (minutes)'],
        'security.app_lock_minutes' => ['value' => 30, 'type' => 'int', 'label' => 'Mobile app: account lock length (minutes)'],
        'security.app_device_limit' => ['value' => 5, 'type' => 'int', 'label' => 'Mobile app: devices a user may be signed in on'],
        'security.app_token_days' => ['value' => 30, 'type' => 'int', 'label' => 'Mobile app: a sign-in stays valid for this many days, then the user signs in with an OTP again (DEC-100)'],
        'ui.density.text' => ['value' => 'sm', 'type' => 'string', 'label' => 'Default text size on every screen: xs | sm | md (Tabler standard) | lg — users can pick their own in Appearance (to-do U3)'],
        'ui.density.space' => ['value' => 'compact', 'type' => 'string', 'label' => 'Default spacing (padding / margins) on every screen: compact | cozy | comfortable (Tabler standard) — users can pick their own in Appearance (to-do U3)'],
        'branding.logo' => ['value' => '', 'type' => 'image', 'label' => 'Site logo — admin header / sidebar (links to the dashboard), login page and PDFs / prints; upload an image (DEC-083)'],
        'backup.monthly_keep' => ['value' => 12, 'type' => 'int', 'label' => 'Monthly database backups kept (DEC-191; 6-hourly, weekly and fortnightly are kept until the next tier up)'],
        'pricing.last_updated_at' => ['value' => '', 'type' => 'string', 'label' => 'Pricing last updated — set automatically on any published-price, vehicle master or accessory change; the app re-syncs its offline data when it moves (DEC-083)'],
        // Settings interface (DEC-091, to-do W13): dealership, application, communication, user behaviour
        'dealership.name' => ['value' => 'Bikaner Motors', 'type' => 'string', 'label' => 'Dealership name'],
        'dealership.legal_name' => ['value' => 'Bikaner Motors Private Limited', 'type' => 'string', 'label' => 'Legal (company) name — receipts, OTF, quotations and prints'],
        'dealership.tagline' => ['value' => '', 'type' => 'string', 'label' => 'Dealership tagline'],
        'branding.menu_logo' => ['value' => 'logo', 'type' => 'string', 'label' => 'Menu logo'],
        'dealership.url' => ['value' => 'https://www.BikanerMotors.com', 'type' => 'string', 'label' => 'Dealership website'],
        'dealership.favicon' => ['value' => '', 'type' => 'image', 'label' => 'Favicon'],
        'dealership.address' => ['value' => '', 'type' => 'string', 'label' => 'Dealership address'],
        'dealership.email' => ['value' => '', 'type' => 'string', 'label' => 'Dealership e-mail'],
        'dealership.phone' => ['value' => '', 'type' => 'string', 'label' => 'Dealership phone'],
        'dealership.gstin' => ['value' => '', 'type' => 'string', 'label' => 'Dealership GSTIN'],
        'display.date_format' => ['value' => 'd-M-Y', 'type' => 'string', 'label' => 'Date format'],
        'display.time_format' => ['value' => 'h:i A', 'type' => 'string', 'label' => 'Time format'],   // DEC-301: 12-hour with AM / PM
        'comms.enabled.mail' => ['value' => true, 'type' => 'bool', 'label' => 'E-mail on'],
        'comms.enabled.sms' => ['value' => true, 'type' => 'bool', 'label' => 'SMS on'],
        'comms.enabled.whatsapp' => ['value' => true, 'type' => 'bool', 'label' => 'WhatsApp on'],
        'comms.enabled.push' => ['value' => true, 'type' => 'bool', 'label' => 'Push notifications on'],
        'mail.smtp.host' => ['value' => '', 'type' => 'string', 'label' => 'SMTP host'],
        'mail.smtp.port' => ['value' => 587, 'type' => 'int', 'label' => 'SMTP port'],
        'mail.smtp.encryption' => ['value' => 'tls', 'type' => 'string', 'label' => 'SMTP encryption'],
        'mail.smtp.username' => ['value' => '', 'type' => 'string', 'label' => 'SMTP user name'],
        'mail.smtp.password' => ['value' => '', 'type' => 'encrypted', 'label' => 'SMTP password'],
        'mail.smtp.from_address' => ['value' => '', 'type' => 'string', 'label' => 'From address'],
        'mail.smtp.from_name' => ['value' => '', 'type' => 'string', 'label' => 'From name'],
        'mail.signature' => ['value' => '', 'type' => 'string', 'label' => 'Mail signature'],
        'ui.appearance_enabled' => ['value' => true, 'type' => 'bool', 'label' => 'Show the Appearance panel to users'],
        'account.can_change_email' => ['value' => false, 'type' => 'bool', 'label' => 'E-mail'],
        'account.can_change_mobile' => ['value' => false, 'type' => 'bool', 'label' => 'Mobile number'],
        'account.can_change_aadhaar' => ['value' => false, 'type' => 'bool', 'label' => 'Aadhaar'],
        'account.can_change_pan' => ['value' => false, 'type' => 'bool', 'label' => 'PAN'],
        'account.can_change_dob' => ['value' => false, 'type' => 'bool', 'label' => 'Date of birth'],
        'account.can_change_doj' => ['value' => false, 'type' => 'bool', 'label' => 'Date of joining'],
        'account.can_change_marital_status' => ['value' => false, 'type' => 'bool', 'label' => 'Marital status'],
        'account.can_change_gender' => ['value' => false, 'type' => 'bool', 'label' => 'Gender'],
        'feature.live_chat' => ['value' => true, 'type' => 'bool', 'label' => 'Live chat'],
        'feature.notifications' => ['value' => true, 'type' => 'bool', 'label' => 'Notifications'],
    ],
];
