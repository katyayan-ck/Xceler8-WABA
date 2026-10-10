<?php

use App\Models\Admin\Person;
use App\Models\Approval\ApprovalRequest;
use App\Models\Comms\CommCall;
use App\Models\Comms\CommTemplate;
use App\Models\Comms\WaThread;
use App\Models\CRM\Enquiry;
use App\Models\Utilities\CommHistory\CommMaster;
use App\Models\Utilities\Docs\Document;
use App\Models\Utilities\Task\Task;
use App\Models\Utilities\Ticket\Ticket;
use App\Models\Vehicle\Variant;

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

    // To-do 1.11: pinned front-end libraries loaded per view, in one place (<x-ui.ag-grid-script /> …)
    'cdn' => [
        'ag_grid' => 'https://cdn.jsdelivr.net/npm/ag-grid-community@36.2.0/dist/ag-grid-community.min.js',
    ],

    'entities' => [
        'ENQUIRY' => ['model' => Enquiry::class, 'url' => 'sales/enquiry/{id}/edit', 'label' => 'Enquiry', 'permission' => 'sls.enqr.vw'],
        // lite edition (DEC-120): no task / ticket / approval / document / template / person / variant-edit screens, so no deep link
        'TASK' => ['model' => Task::class, 'url' => null, 'label' => 'Task', 'permission' => 'utl.task.vw'],
        'TICKET' => ['model' => Ticket::class, 'url' => null, 'label' => 'Ticket', 'permission' => 'utl.tckt.vw'],
        'APPROVAL' => ['model' => ApprovalRequest::class, 'url' => null, 'label' => 'Approval', 'permission' => 'utl.appr.vw'],
        'DOC' => ['model' => Document::class, 'url' => null, 'label' => 'Document', 'permission' => 'utl.docs.vw'],
        'VEHICLE' => ['model' => Variant::class, 'url' => 'vehicle/variant', 'label' => 'Vehicle', 'permission' => 'veh.var.vw'],
        'PERSON' => ['model' => Person::class, 'url' => null, 'label' => 'Person', 'permission' => 'org.prsn.vw'],
        'TEMPLATE' => ['model' => CommTemplate::class, 'url' => null, 'label' => 'Template', 'permission' => 'utl.tpl.vw'],
        'WA_THREAD' => ['model' => WaThread::class, 'url' => 'utils/whatsapp/{id}', 'label' => 'WhatsApp conversation', 'permission' => 'utl.comm.wa_inbox'],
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

    'docs' => [
        'kinds' => ['IMAGE', 'DOCUMENT', 'INFORMATION'],
        'collections' => ['docs', 'kyc', 'quote-pdf', 'thread-docs', 'wa-inbound', 'call-recordings'],
        'disk' => 'public',
        'cart_group' => '_temp',
    ],

    // Settings defaults (seed pack; the admin screen shows them, `Settings::get()` falls back to them)
    'settings' => [
        'brand.name' => ['value' => 'BMPL', 'type' => 'string', 'label' => 'Brand name'],
        'chat.edit_window_minutes' => ['value' => 15, 'type' => 'int', 'label' => 'Remark edit window (minutes)'],
        'docs.max_upload_kb' => ['value' => 10240, 'type' => 'int', 'label' => 'Max upload size (KB)'],
        'docs.allowed_mimes' => ['value' => 'jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,csv,txt,mp3,mp4,wav', 'type' => 'string', 'label' => 'Allowed file types'],
        'docs.purge_after_days' => ['value' => 30, 'type' => 'int', 'label' => 'Purge deleted documents after (days)'],
        // DEC-114 (to-do 3.6 O5): hourly health alerts — off until the owner switches them on
        'monitor.alerts_enabled' => ['value' => false, 'type' => 'bool', 'label' => 'Monitoring: send hourly health alerts (failed jobs, queue backlog, low disk, log errors)'],
        'monitor.alert_permission' => ['value' => 'utl.supp.ad', 'type' => 'string', 'label' => 'Monitoring: alerts go to active users holding this permission'],
        'monitor.disk_free_min_pct' => ['value' => 10, 'type' => 'int', 'label' => 'Monitoring: alert when free disk falls below (%)'],
        'monitor.queue_max_wait_minutes' => ['value' => 30, 'type' => 'int', 'label' => 'Monitoring: alert when the oldest queued job has waited longer than (minutes)'],
        'monitor.errors_per_hour_max' => ['value' => 20, 'type' => 'int', 'label' => 'Monitoring: alert when more errors than this are logged in an hour'],
        'support.max_screenshot_kb' => ['value' => 4096, 'type' => 'int', 'label' => 'Support requests: largest screenshot accepted (KB)'],
        'notify.quiet_hours' => ['value' => '', 'type' => 'string', 'label' => 'Quiet hours (HH:MM-HH:MM, blank = none)'],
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
        'whatsapp.driver' => ['value' => 'sandbox', 'type' => 'string', 'label' => 'WhatsApp driver'],
        'whatsapp.webhook_secret' => ['value' => '', 'type' => 'encrypted', 'label' => 'WhatsApp webhook secret'],
        'telephony.driver' => ['value' => 'sandbox', 'type' => 'string', 'label' => 'Telephony driver'],
        'telephony.mask' => ['value' => true, 'type' => 'bool', 'label' => 'Mask customer numbers'],
        'telephony.recording_grace_minutes' => ['value' => 30, 'type' => 'int', 'label' => 'Recording grace period (minutes)'],
        'comms.promo_window' => ['value' => '10:00-18:00', 'type' => 'string', 'label' => 'Promotional send window'],
        'comms.webhook_secret' => ['value' => '', 'type' => 'encrypted', 'label' => 'Comms webhook signing secret'],
        'mail.redirect_to' => ['value' => '', 'type' => 'string', 'label' => 'Redirect every email to (dev safety; blank = off)'],
        'mail.allowed_from' => ['value' => '', 'type' => 'string', 'label' => 'Extra allowed From addresses (comma separated)'],
        'sms.dlt_required' => ['value' => true, 'type' => 'bool', 'label' => 'Require DLT mapping for transactional SMS'],
        'sms.default_header' => ['value' => 'BMPLTX', 'type' => 'string', 'label' => 'Default SMS sender header'],
        'whatsapp.session_hours' => ['value' => 24, 'type' => 'int', 'label' => 'WhatsApp customer-care window (hours)'],
        'comms.max_attempts' => ['value' => 3, 'type' => 'int', 'label' => 'Send attempts before an outbox row fails'],
        'templates.strict_locale' => ['value' => false, 'type' => 'bool', 'label' => 'Fail when a template locale is missing'],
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
        'security.csp_mode' => ['value' => 'report', 'type' => 'string', 'label' => 'Content Security Policy: off | report (log violations only) | enforce'],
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
        'display.time_format' => ['value' => 'H:i', 'type' => 'string', 'label' => 'Time format'],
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
