<?php

/*
| Business notifications (DEC-214, FRS 21 §6): title and body of each trigger of App\Services\Platform\Notify\BusinessNotifier.
| Placeholders are filled by the notifier; keep them when rewording.
*/

return [
    // enquiry / quotation
    'enquiry_created' => ['title' => 'New enquiry :enquiry', 'body' => ':customer — :model (from :origin).'],
    'enquiry_assigned' => ['title' => 'Enquiry :enquiry assigned to you', 'body' => ':customer — :model. You are its :role.'],
    'enquiry_unassigned' => ['title' => 'Enquiry :enquiry moved', 'body' => ':customer — another :role now handles it.'],
    'enquiry_lost' => ['title' => 'Enquiry :enquiry marked lost', 'body' => ':customer — :model. Please verify the reason.'],
    'enquiry_exchange' => ['title' => 'Exchange interest on :enquiry', 'body' => ':customer wants to exchange a vehicle (:model enquiry).'],
    'enquiry_finance' => ['title' => 'Finance interest on :enquiry', 'body' => ':customer is interested in finance (:model enquiry).'],
    'quotation_created' => ['title' => 'Quotation :ref raised', 'body' => ':customer — :model (enquiry :enquiry).'],
    'quotation_revised' => ['title' => 'Quotation :ref revised', 'body' => ':customer — :model (enquiry :enquiry).'],

    // booking journey
    'booking_created' => ['title' => 'Booking :booking created', 'body' => ':model — booking amount :amount.'],
    'booking_kyc_done' => ['title' => 'KYC completed — :booking', 'body' => 'The customer KYC of :booking is complete.'],
    'booking_dms_done' => ['title' => 'DMS details saved — :booking', 'body' => 'The order of :booking is in the DMS; the OTF / invoicing can follow.'],
    'booking_otf_saved' => ['title' => 'Transaction sheet saved — :booking', 'body' => 'The OTF / VOTF of :booking was saved.'],
    'booking_invoiced' => ['title' => 'Booking :booking invoiced', 'body' => ':model — next: insurance, registration and delivery.'],
    'booking_insurance_done' => ['title' => 'Insurance done — :booking', 'body' => 'The insurance of :booking is recorded.'],
    'booking_rto_done' => ['title' => 'RTO details saved — :booking', 'body' => 'The RTO / registration of :booking is recorded.'],
    'booking_retail_done' => ['title' => 'Finance retail done — :booking', 'body' => 'The finance retail of :booking is complete.'],
    'booking_payout_done' => ['title' => 'Finance payout done — :booking', 'body' => 'The financier payout of :booking is recorded.'],
    'booking_do_done' => ['title' => 'Delivery order received — :booking', 'body' => 'The financier DO of :booking is recorded.'],
    'booking_delivered' => ['title' => 'Vehicle delivered — :booking', 'body' => ':model delivered. CRM: the delivery feedback call is due.'],
    'booking_on_hold' => ['title' => 'Booking :booking on hold', 'body' => ':model — the booking was put on hold.'],
    'booking_restored' => ['title' => 'Booking :booking restored', 'body' => ':model — the booking is active again.'],
    'booking_hold_removed' => ['title' => 'Booking :booking off hold', 'body' => ':model — the hold was removed.'],
    'booking_cancelled' => ['title' => 'Booking :booking cancelled', 'body' => ':model — accounts: a refund may follow; CRM: the cancellation call is due.'],
    'booking_refund_requested' => ['title' => 'Refund requested — :booking', 'body' => 'A refund of the cancelled booking :booking waits for accounts.'],
    'booking_refund_requested_again' => ['title' => 'Refund requested again — :booking', 'body' => 'A rejected refund of :booking was requested again.'],
    'booking_refunded' => ['title' => 'Refund paid — :booking', 'body' => 'The refund of :booking was paid.'],
    'booking_refund_rejected' => ['title' => 'Refund rejected — :booking', 'body' => 'The refund request of :booking was rejected.'],
    'booking_refund_cancelled' => ['title' => 'Refund request withdrawn — :booking', 'body' => 'The refund request of :booking was withdrawn; the booking is back.'],
    'booking_exchange_updated' => ['title' => 'Exchange updated — :booking', 'body' => 'The exchange / scrappage case of :booking changed.'],
    'booking_receipt_added' => ['title' => 'Receipt :receipt — :booking', 'body' => 'Amount :received received for :booking.'],
    'booking_receipt_changed' => ['title' => 'Receipt :receipt :change — :booking', 'body' => 'A receipt of :booking was :change. Please review.'],
    'booking_dummy_activated' => ['title' => 'Dummy booking activated — :booking', 'body' => 'The dummy entry :booking is now an active booking.'],

    // CRM
    'concern_opened' => ['title' => 'Customer concern :ref opened', 'body' => 'A CRM feedback call raised a concern on your customer. Please act on it.'],
    'concern_closed' => ['title' => 'Customer concern :ref closed', 'body' => 'The concern was closed.'],

    // pricing, imports
    'pricing_failed' => ['title' => 'Pricing problem: :what', 'body' => ':reason'],
    'prices_published' => ['title' => 'New prices published', 'body' => 'Price lists :lists are live. Check open quotations.'],
    'price_hold' => ['title' => 'Price list :list on hold', 'body' => 'Quotations and bookings on :list are blocked until it is released.'],
    'price_released' => ['title' => 'Price list :list released', 'body' => 'Quotations and bookings on :list are open again.'],
    'import_done' => ['title' => ':what import finished', 'body' => ':done rows written, :rejected rejected.'],
    'import_failed' => ['title' => ':what import failed', 'body' => ':reason'],

    // people, system
    'user_created' => ['title' => 'Welcome to Xceler8', 'body' => 'Your login :username is ready. Open My Account to check your details.'],
    'password_reset' => ['title' => 'Your password was reset', 'body' => 'An administrator reset your password. If you did not ask for it, tell IT at once.'],
    'password_changed' => ['title' => 'Your password was changed', 'body' => 'If this was not you, tell IT at once.'],
    'access_changed' => ['title' => 'Access changed — :user', 'body' => 'The :what of :user changed.'],
    'employee_moved' => ['title' => 'Employee :employee moved', 'body' => 'Placement changed (:reason).'],
    'system_backup_failed' => ['title' => 'Backup failed', 'body' => ':detail'],
    'system_reset' => ['title' => 'System reset run', 'body' => ':detail'],
    'system_access_rule' => ['title' => 'Access map changed', 'body' => ':detail'],
    'digest_followups' => ['title' => ':count follow-ups due', 'body' => ':detail'],
    'digest_tasks' => ['title' => ':count tasks due', 'body' => ':detail'],
    'digest_documents' => ['title' => ':count documents expiring', 'body' => ':detail'],
    'digest_pending_bookings' => ['title' => ':count bookings pending', 'body' => ':detail'],

    // My Docs (DEC-225)
    'docs_shared' => ['title' => ':by shared ":name" with you', 'body' => 'You can :level it in My Docs.'],
];
