<?php

declare(strict_types=1);

namespace App\Services\Platform\Notify;

use App\Models\Admin\Employee;
use App\Models\CRM\CrmFeedback;
use App\Models\CRM\Enquiry;
use App\Models\CRM\Quotation;
use App\Models\Module\Booking\Booking;
use App\Models\User;
use App\Services\Platform\Settings\SettingsService;
use App\Services\Waba\WabaEventMessageService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The business notifications of FRS 21 §6 (DEC-214) — one method per trigger of the catalogue (the row id is in each
 * method's doc). Every method resolves its recipients and writes an **in-app** notification (the bell, the app's inbox)
 * through Notify; it never throws: a failure is logged and the caller's save goes on.
 *
 * Other channels are prepared but switched off until the owner words the messages (D-30, FRS 21 §6.4):
 *  - mobile push: add `'FCM' => true` to the channels in `send()`;
 *  - customer SMS / WhatsApp / email: the commented `Sms::send()` / `WhatsApp::send()` / `Email::send()` lines in the
 *    customer methods (each needs an ACTIVE template of that code, the provider set up and the customer's consent).
 *
 * The whole family is switched off with the site setting `notify.business_enabled`. Message text:
 * `resources/lang/en/notifications.php` (`{trigger}.title` / `.body`, `:placeholders`).
 *
 *   app(BusinessNotifier::class)->bookingCreated($booking);
 */
final class BusinessNotifier
{
    // No constructor dependencies: `app(BusinessNotifier::class)` can never fail inside a caller's save; Notify and the
    // settings are resolved inside send()'s guarded block.

    // ───────────────────────────── enquiry / quotation (S1–S9)

    /** S1 — an enquiry was created: its consultant, else the branch's CRE / CRM (enquiry view holders of the branch). */
    public function enquiryCreated(Enquiry $enquiry, string $origin = 'screen'): void
    {
        $owners = $this->usersOfCodes([$enquiry->getAttribute('x8_sc_code'), $enquiry->getAttribute('assigned_cre_code'), $enquiry->getAttribute('assigned_crm_code')]);
        $to = $owners ?: $this->holders(['sls.enqr.ed'], $this->branchOf($enquiry));
        $this->send('enquiry_created', $to, 'ENQUIRY', (int) $enquiry->getKey(), $this->enquiryVars($enquiry) + ['origin' => $origin]);
        // Customer thank-you (template 'enquiry.created', consent needed):
        // Sms::send(['to' => (string) $enquiry->getAttribute('mobile'), 'template' => 'enquiry.created', 'vars' => $this->enquiryVars($enquiry), 'ref_type' => 'ENQUIRY', 'ref_id' => (int) $enquiry->getKey(), 'idempotency_key' => 'enquiry:'.$enquiry->getKey().':created:sms']);
        // WhatsApp::send(['to' => (string) $enquiry->getAttribute('mobile'), 'template' => 'enquiry.created', 'vars' => $this->enquiryVars($enquiry), 'ref_type' => 'ENQUIRY', 'ref_id' => (int) $enquiry->getKey()]);
    }

    /** S2 — an enquiry was assigned to someone new (consultant / CRE / CRM): the new assignee, and the previous one. */
    public function enquiryAssigned(Enquiry $enquiry, string $role, ?string $newCode, ?string $oldCode = null): void
    {
        $vars = $this->enquiryVars($enquiry) + ['role' => $role];
        $this->send('enquiry_assigned', $this->usersOfCodes([$newCode]), 'ENQUIRY', (int) $enquiry->getKey(), $vars, key: "assigned:{$role}:{$newCode}");
        if ($oldCode !== null && $oldCode !== '' && $oldCode !== $newCode) {
            $this->send('enquiry_unassigned', $this->usersOfCodes([$oldCode]), 'ENQUIRY', (int) $enquiry->getKey(), $vars, key: "unassigned:{$role}:{$oldCode}:{$newCode}");
        }
    }

    /** S5 — an enquiry was marked lost: CRM (feedback / verification holders of the branch). */
    public function enquiryLost(Enquiry $enquiry): void
    {
        $this->send('enquiry_lost', $this->holders(['sls.fdbk.vw'], $this->branchOf($enquiry)), 'ENQUIRY', (int) $enquiry->getKey(), $this->enquiryVars($enquiry));
    }

    /** S6 — exchange / finance interest captured on an enquiry: the used-car or vehicle-finance team of the branch. */
    public function enquiryInterest(Enquiry $enquiry, string $what): void
    {
        $codes = $what === 'exchange' ? ['sls.exch.enq_vw', 'sls.bkng.exchange'] : ['sls.fin.enq_vw', 'sls.bkng.finance'];
        $this->send('enquiry_'.$what, $this->holders($codes, $this->branchOf($enquiry)), 'ENQUIRY', (int) $enquiry->getKey(), $this->enquiryVars($enquiry));
    }

    /** S8 — a quotation was raised / revised: the enquiry's consultant and their reporting manager. */
    public function quotationSaved(Quotation $quotation, bool $created): void
    {
        $enquiryNo = (string) ($quotation->getAttribute('enquiry_no') ?? '');
        $enquiry = $enquiryNo !== '' ? Enquiry::query()->where('enquiry_no', $enquiryNo)->first() : null;
        $owners = $enquiry ? $this->usersOfCodes([$enquiry->getAttribute('x8_sc_code')]) : [];
        $creator = (int) ($quotation->getAttribute('created_by') ?? 0);
        $to = [...$owners, ...$this->managersOf([...$owners, $creator])];
        $vars = ['ref' => 'QT-'.$quotation->getKey()] + ($enquiry ? $this->enquiryVars($enquiry) : ['customer' => '', 'enquiry' => $enquiryNo, 'model' => '']);
        $this->send($created ? 'quotation_created' : 'quotation_revised', $to, 'QUOTE', (int) $quotation->getKey(), $vars,
            key: $created ? null : 'rev:'.microtime(true));
        // Customer copy with the PDF (template 'quotation.sent'):
        // Email::send(['to' => $customerEmail, 'template' => 'quotation.sent', 'vars' => $vars, 'attachments' => [$pdfPath], 'ref_type' => 'QUOTE', 'ref_id' => (int) $quotation->getKey()]);
        // WhatsApp::send(['to' => $customerMobile, 'template' => 'quotation.sent', 'vars' => $vars, 'media' => $pdfUrl, 'ref_type' => 'QUOTE', 'ref_id' => (int) $quotation->getKey()]);
    }

    // ───────────────────────────── booking journey (S10–S26)

    /** S10 — a booking was created: the consultant, their manager and the back office (DMS holders) of the branch. */
    public function bookingCreated(Booking $booking): void
    {
        $owners = $this->bookingOwners($booking);
        $to = [...$owners, ...$this->managersOf($owners), ...$this->holders(['sls.bkng.dms'], $this->branchOf($booking))];
        $this->send('booking_created', $to, 'BOOKING', (int) $booking->getKey(), $this->bookingVars($booking));
        $this->customer('booking.created', $booking);
    }

    /**
     * S12–S26 — a booking step was recorded. `$step` is a key of `notifications.php` (`booking_{step}`); the recipients
     * are the consultant plus the team that acts next (permission holders of the branch), as listed per step below.
     */
    public function bookingStep(Booking $booking, string $step, array $extra = []): void
    {
        $extra += ['receipt' => '', 'received' => '', 'change' => ''];
        $next = match ($step) {
            'kyc_done' => [],
            'dms_done' => ['sls.bkng.invoice'],                          // next: OTF / VOTF and invoicing
            'otf_saved' => ['sls.bkng.invoice'],
            'invoiced' => ['sls.bkng.insurance', 'sls.bkng.rto', 'sls.bkng.delivery'],
            'insurance_done', 'rto_done' => [],
            'retail_done', 'payout_done', 'do_done' => ['sls.bkng.refund', 'acc.rcpt.vw'],   // accounts
            'delivered' => ['sls.fdbk.vw'],                               // CRM: the feedback call
            'on_hold', 'restored', 'hold_removed' => [],
            'cancelled' => ['sls.bkng.refund', 'sls.fdbk.vw'],            // accounts (refund) + CRM
            'refund_requested', 'refund_requested_again' => ['sls.bkng.refund', 'sls.rfnd.bcnl_requested_vw'],
            'refunded', 'refund_rejected', 'refund_cancelled' => [],
            'exchange_updated' => ['sls.bkng.exchange'],
            'receipt_added' => [],
            'receipt_changed' => ['acc.rcpt.ed'],                         // an edited / deleted receipt — accounts manager
            'dummy_activated' => ['sls.bkng.dms'],
            default => [],
        };
        $owners = $this->bookingOwners($booking);
        $to = [...$owners, ...($next ? $this->holders($next, $this->branchOf($booking)) : [])];
        if (in_array($step, ['cancelled', 'on_hold'], true)) {
            $to = [...$to, ...$this->managersOf($owners)];
        }
        $kind = in_array($step, ['receipt_changed', 'cancelled'], true) ? 'A' : 'N';
        $this->send('booking_'.$step, $to, 'BOOKING', (int) $booking->getKey(), $this->bookingVars($booking) + $extra, $kind,
            key: $step.':'.($extra['key'] ?? (string) ($booking->getAttribute('updated_at') ?? microtime(true))));

        if (in_array($step, ['receipt_added', 'invoiced', 'insurance_done', 'rto_done', 'delivered', 'cancelled', 'refunded'], true)) {
            $this->customer('booking.'.$step, $booking, $extra);
        }
    }

    /** S27 — a CRM feedback concern was opened (alert) or closed: the consultant and their upline / the concern's raiser. */
    public function concern(CrmFeedback $feedback, bool $opened, array $people = []): void
    {
        $users = array_values(array_filter(array_map(
            fn (array $p) => User::query()->where('username', $p['username'] ?? '')->value('id'),
            array_filter([$people['consultant'] ?? null, ...($people['upline'] ?? [])])
        )));
        $to = $opened ? $users : [...$users, (int) ($feedback->getAttribute('created_by') ?? 0)];
        $this->send($opened ? 'concern_opened' : 'concern_closed', $to, 'CONCERN', (int) $feedback->getKey(),
            ['ref' => (string) $feedback->getKey()], $opened ? 'A' : 'N');
    }

    // ───────────────────────────── pricing, imports (R1–R5)

    /** R1 / R4 — a pricing step or a recalculation failed: the session's starter and the pricing managers. */
    public function pricingFailed(string $what, ?int $startedBy, string $reason): void
    {
        $this->send('pricing_failed', [...array_filter([$startedBy]), ...$this->holders(['prc.wkfl.mg'])], 'PRICING', null,
            ['what' => $what, 'reason' => mb_substr($reason, 0, 200)], 'A', key: md5($what.$reason.date('YmdH')));
    }

    /** R2 — prices were published: the pricing team and everyone who quotes or books. */
    public function pricesPublished(?int $sessionId, string $lists): void
    {
        $this->send('prices_published', $this->holders(['prc.wkfl.mg', 'sls.quot.cr', 'sls.bkng.cr']), 'PRICING', $sessionId, ['lists' => $lists]);
    }

    /** R3 — a price-list hold was placed (alert) or released: everyone who quotes or books. */
    public function priceHold(string $list, bool $held): void
    {
        $this->send($held ? 'price_hold' : 'price_released', $this->holders(['sls.quot.cr', 'sls.bkng.cr', 'prc.wkfl.mg']), 'PRICING', null,
            ['list' => $list], $held ? 'A' : 'N', key: $list.':'.($held ? 'h' : 'r').':'.date('YmdHi'));
    }

    /** R5 — an import finished or failed: the uploader. */
    public function importFinished(?int $userId, string $what, bool $ok, int $done = 0, int $rejected = 0, string $reason = ''): void
    {
        $this->send($ok ? 'import_done' : 'import_failed', array_filter([$userId]), 'SYSTEM', null,
            ['what' => $what, 'done' => $done, 'rejected' => $rejected, 'reason' => mb_substr($reason, 0, 200)], $ok ? 'N' : 'A',
            key: md5($what.$userId.microtime()));
    }

    // ───────────────────────────── people, system (H1–H5, Y1–Y5)

    /** H1 — a login was created: the new user (welcome) and the user managers. */
    public function userCreated(User $user): void
    {
        $this->send('user_created', [(int) $user->getKey()], 'PERSON', null, ['username' => (string) $user->username]);
        // Welcome mail / SMS with a set-password link (template 'user.welcome'; never a password in clear):
        // Email::send(['to' => $user->person?->primary_email, 'template' => 'user.welcome', 'vars' => ['username' => $user->username, 'link' => $setPasswordUrl]]);
    }

    /** H2 — a password was reset by an admin or changed by the user: the user (security notice). */
    public function passwordChanged(User $user, bool $byAdmin): void
    {
        $this->send($byAdmin ? 'password_reset' : 'password_changed', [(int) $user->getKey()], 'PERSON', null, [], 'A',
            key: (string) now()->timestamp, includeActor: true);
        // Security mail (template 'security.password_changed'):
        // Email::send(['to' => $user->person?->primary_email, 'template' => 'security.password_changed', 'vars' => ['when' => now()->format('d-m-Y H:i')]]);
    }

    /** H3 — the user's designation, permissions or data scope changed: the user and their reporting manager. */
    public function accessChanged(User $user, string $what): void
    {
        $id = (int) $user->getKey();
        $this->send('access_changed', [$id, ...$this->managersOf([$id])], 'PERSON', null,
            ['user' => (string) $user->display_name, 'what' => $what], key: $what.':'.now()->timestamp);
    }

    /** H4 — an employee's placement changed (journey row): the employee, the old and new manager, HR (`org.empl.ed`). */
    public function employeeMoved(Employee $employee, string $reason, ?string $oldManagerCode = null): void
    {
        $self = $this->usersOfCodes([(string) $employee->code]);
        $managers = $this->usersOfCodes([(string) $employee->getAttribute('reporting_manager_code'), (string) $oldManagerCode]);
        $this->send('employee_moved', [...$self, ...$managers, ...$this->holders(['org.empl.ed'])], 'PERSON', null,
            ['employee' => (string) $employee->code, 'reason' => str_replace('_', ' ', $reason)], key: $reason.':'.now()->timestamp);
    }

    /** Y1 / Y2 — a system event superadmins should know about (backup failed, reset, access map, Login As). */
    public function system(string $what, string $detail, bool $alert = false): void
    {
        $this->send('system_'.$what, $this->superadmins(), 'SYSTEM', null, ['detail' => mb_substr($detail, 0, 200)], $alert ? 'A' : 'N',
            key: md5($what.$detail.date('YmdH')));
    }

    /**
     * Y6 — My Docs: a file, folder or pack was shared with people (DEC-225). `$refType` DOC / DOC_FOLDER / DOC_PACK opens
     * it in My Docs; `$key` keeps one notice per share.
     *
     * @param  list<int>  $userIds
     */
    public function docsShared(array $userIds, string $refType, int $refId, string $name, string $level, string $by, string $key): void
    {
        $this->send('docs_shared', $userIds, $refType, $refId, ['name' => $name, 'level' => $level, 'by' => $by], key: $key);
    }

    /** S3 / Y5 / Y3 / S11 — the morning digest of one user (follow-ups, tasks, documents, pending bookings due). */
    public function digest(int $userId, string $what, int $count, string $detail = ''): void
    {
        if ($count > 0) {
            $this->send('digest_'.$what, [$userId], 'SYSTEM', null, ['count' => $count, 'detail' => $detail], key: $what.':'.date('Ymd'));
        }
    }

    // ───────────────────────────── plumbing

    /**
     * Write the in-app notification (the only switched-on channel, DEC-214) — never throws.
     *
     * @param  list<int|null>  $userIds
     * @param  array<string, scalar|null>  $vars
     * @param  bool  $includeActor  also the user who caused it (security notices about their own account)
     */
    private function send(string $trigger, array $userIds, string $refType, ?int $refId, array $vars, string $kind = 'N', ?string $key = null, bool $includeActor = false): void
    {
        try {
            if (! (bool) app(SettingsService::class)->get('notify.business_enabled', true)) {
                return;
            }
            $actor = auth(backpack_guard_name())->id();
            $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), fn (int $id) => $id > 0 && ($includeActor || $id !== (int) $actor))));
            if ($ids === []) {
                return;
            }
            $vars = array_map(fn ($v) => (string) $v, $vars);
            app(NotifyService::class)->toMany($ids)->kind($kind)->about($refType, $refId)
                ->title(__("notifications.{$trigger}.title", $vars))
                ->body(__("notifications.{$trigger}.body", $vars))
                ->channels(['INAPP' => true])
                // + mobile push:            ->channels(['INAPP' => true, 'FCM' => true])
                // + staff e-mail / WhatsApp: ->channels(['INAPP' => true, 'FCM' => true, 'EMAIL' => ['template' => 'notify.generic'], 'WHATSAPP' => ['template' => 'notify.generic']])
                ->actor($actor ? (int) $actor : null)
                ->notifySelf($includeActor)
                ->idempotency("biz:{$trigger}:{$refType}:".($refId ?? 0).':'.($key ?? 'once'))
                ->send();
        } catch (Throwable $e) {
            Log::warning('[BusinessNotifier] not sent', ['trigger' => $trigger, 'ref' => $refType.':'.$refId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * The customer's copy of a booking step. SMS / e-mail stay switched off (D-30); WhatsApp event messages go through
     * `WabaEventMessageService` when the event is switched on in Settings `whatsapp.event_messages` (DEC-370): booking
     * created → booking confirmation, RTO done → RC information, delivered → congratulations with the delivery photo.
     *
     * @param  array<string, mixed>  $extra
     */
    private function customer(string $template, Booking $booking, array $extra = []): void
    {
        $event = match ($template) {
            'booking.created' => WabaEventMessageService::BOOKING_CONFIRMATION,
            'booking.rto_done' => WabaEventMessageService::RC_INFORMATION,
            'booking.delivered' => WabaEventMessageService::DELIVERY_CONGRATS,
            default => null,
        };
        if ($event !== null) {
            app(WabaEventMessageService::class)->send($event, $booking);   // never throws; off until switched on
        }
        // $mobile = (string) ($booking->getAttribute('mobile') ?? Enquiry::query()->whereKey($booking->getAttribute('enquiry_id'))->value('mobile'));
        // $vars = $this->bookingVars($booking) + $extra;
        // $key = $template.':'.$booking->getKey().':'.($extra['key'] ?? 'once');
        // Sms::send(['to' => $mobile, 'template' => $template, 'vars' => $vars, 'ref_type' => 'BOOKING', 'ref_id' => (int) $booking->getKey(), 'idempotency_key' => $key.':sms']);
        // WhatsApp::send(['to' => $mobile, 'template' => $template, 'vars' => $vars, 'ref_type' => 'BOOKING', 'ref_id' => (int) $booking->getKey(), 'idempotency_key' => $key.':wa']);
        // Email::send(['to' => $customerEmail, 'template' => $template, 'vars' => $vars, 'ref_type' => 'BOOKING', 'ref_id' => (int) $booking->getKey(), 'idempotency_key' => $key.':mail']);
    }

    /**
     * Users of owner codes as the sales tables store them: a user id, an employee code, a person code or a username.
     *
     * @param  list<string|int|null>  $codes
     * @return list<int>
     */
    private function usersOfCodes(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map(fn ($c) => trim((string) $c), $codes), fn ($c) => $c !== '')));
        if ($codes === []) {
            return [];
        }
        $numeric = array_values(array_filter($codes, 'ctype_digit'));

        return User::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereIn('emp_code', $codes)->orWhereIn('person_code', $codes)->orWhereIn('username', $codes)
                ->when($numeric !== [], fn ($w) => $w->orWhereIn('id', $numeric)))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The reporting managers of users (their employee's `reporting_manager_code`).
     *
     * @param  list<int>  $userIds
     * @return list<int>
     */
    private function managersOf(array $userIds): array
    {
        $codes = Employee::query()->whereIn('code', User::query()->whereIn('id', array_filter($userIds))->whereNotNull('emp_code')->pluck('emp_code'))
            ->pluck('reporting_manager_code')->filter()->all();

        return $this->usersOfCodes(array_values($codes));
    }

    /**
     * Active holders of any of the permissions; with a branch, those placed in it (all holders when nobody is).
     *
     * @param  list<string>  $codes
     * @return list<int>
     */
    private function holders(array $codes, ?string $branch = null): array
    {
        $query = User::permission($codes)->where('is_active', true);
        if ($branch) {
            $inBranch = (clone $query)->whereHas('employee', fn ($e) => $e->where('primary_branch_code', $branch))->pluck('id')->all();
            if ($inBranch !== []) {
                return array_map('intval', $inBranch);
            }
        }

        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> */
    private function superadmins(): array
    {
        return User::role('superadmin')->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> the booking's consultant (person code) and creator */
    private function bookingOwners(Booking $booking): array
    {
        return [...$this->usersOfCodes([$booking->getAttribute('consultant')]), (int) ($booking->getAttribute('created_by') ?? 0)];
    }

    private function branchOf(Enquiry|Booking $record): ?string
    {
        return ($record->getAttribute('branch_code') ?? $record->getAttribute('dealer_branch')) ?: null;
    }

    /** @return array<string, string> */
    private function enquiryVars(Enquiry $enquiry): array
    {
        return ['enquiry' => (string) ($enquiry->getAttribute('enquiry_no') ?: 'XENQ-'.$enquiry->getKey()),
            'customer' => (string) $enquiry->getAttribute('name'), 'model' => (string) $enquiry->getAttribute('model')];
    }

    /** @return array<string, string> */
    private function bookingVars(Booking $booking): array
    {
        return ['booking' => (string) ($booking->getAttribute('votf_no') ?: $booking->getAttribute('enq_no') ?: 'B-'.$booking->getKey()),
            'model' => (string) ($booking->getAttribute('model_code') ?? ''), 'amount' => (string) ($booking->getAttribute('booking_amount') ?? '')];
    }
}
