<?php

declare(strict_types=1);

namespace App\Services\Sales\Enquiry;

use App\Models\Admin\Employee;
use App\Models\CRM\CreFollowup;
use App\Models\CRM\Enquiry;
use App\Models\CRM\EnquiryFollowup;
use App\Models\User;
use App\Models\Waba\WabaConversation;
use App\Services\EnquiryReferenceService;
use App\Services\OrgService;
use App\Services\Platform\Chat\ChatService;
use App\Services\Platform\Notify\BusinessNotifier;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * WhatsApp campaign enquiries (DEC-125, DEC-128, lite): the only way to create, edit, assign, follow up and move the
 * status of an enquiry — there are no enquiry screens; the WhatsApp campaign module calls these functions. Every
 * function works on WhatsApp campaign enquiries only (`current_origin` = WHATSAPP, the "WhatsApp Campaign Enquiries"
 * listing): create() always makes one, the others refuse any other enquiry. Invalid input throws ValidationException
 * (field => messages); every write is recorded on the enquiry's timeline (Chat). The actor defaults to the signed-in admin.
 *
 *   $enquiries = app(WhatsappEnquiryService::class);
 *   $e = $enquiries->createCampaignEnquiry('CMP-2026-118', '9876543210', 'Ravi Kumar', ['segment' => 'PV']);   // DEC-271: the short form
 *   $e = $enquiries->create(['mobile' => '9876543210', 'lead_datetime' => '2026-10-10 11:30', 'wapp_campaign_name' => 'Diwali PV', 'wapp_campaign_date' => '2026-10-08']);
 *   $enquiries->assign($e, WhatsappEnquiryService::ROLE_CRE, 'EMP0042');           // FSC / CRE / CRM; null unassigns
 *   $enquiries->addFollowUp($e, WhatsappEnquiryService::ROLE_FSC, ['remarks' => 'Called', 'next_followup_date' => '2026-10-12']);
 *   $enquiries->updateStatus($e, 'Lost', ['lost_reason' => 'LOST_TO_COMPETITION']);
 *
 * Every use case is covered by the tests of this service.
 */
class WhatsappEnquiryService
{
    public const ROLE_FSC = 'FSC';

    public const ROLE_CRE = 'CRE';

    public const ROLE_CRM = 'CRM';

    public const ROLES = [self::ROLE_FSC, self::ROLE_CRE, self::ROLE_CRM];

    /** Stages that close an enquiry as lost and need a lost reason (owner 09-10). */
    public const LOST_STAGES = ['Lost', 'Dropped'];

    /** Stages after which an enquiry is no longer open (DEC-356; the Duplicate enquiries list uses the same rule). */
    public const OPEN_EXCLUDED_STAGES = ['Lost', 'Dropped', 'Delivered'];

    /** The origin of every enquiry this service handles (DEC-128). */
    public const ORIGIN = 'WHATSAPP';

    /**
     * Short names createCampaignEnquiry() accepts for enquiry fields (DEC-271): short name => field.
     *
     * @var array<string, string>
     */
    public const CAMPAIGN_ALIASES = [
        'campaign_name' => 'wapp_campaign_name', 'campaign_date' => 'wapp_campaign_date',
        'campaign_segment' => 'wapp_campaign_segment', 'campaign_model' => 'wapp_campaign_model',
        'segment' => 'segment_code', 'model' => 'model_code', 'variant' => 'variant_code', 'color' => 'color_code',
        'colour' => 'color_code', 'pincode' => 'zipcode',
    ];

    /** Inject `EnquiryReferenceService`, `EnquiryAudienceService`, `EnquiryService` and `EnquiryFollowupService`. */
    public function __construct(
        private readonly EnquiryReferenceService $references,
        private readonly EnquiryAudienceService $audience,
        private readonly EnquiryService $enquiries,
        private readonly EnquiryFollowupService $followups,
    ) {}

    /** An enquiry by any reference: id, `XENQ-12`, enquiry / quick enquiry number or DMS number (`EN-…`); else null. */
    public function find(mixed $reference): ?Enquiry
    {
        $ref = is_string($reference) ? trim($reference) : $reference;
        if (is_string($ref) && preg_match('/^XENQ-(\d+)$/i', $ref, $m)) {
            return Enquiry::query()->find((int) $m[1]);
        }

        return Enquiry::resolveByAnyReference($ref)
            ?? (is_string($ref) && $ref !== '' ? Enquiry::query()->where('dms_enq_no', strtoupper($ref))->first() : null);
    }

    /**
     * Create a WhatsApp campaign enquiry. Required (owner 10-10): `mobile` (customer contact number, 10 digits),
     * `lead_datetime` (Lead Date & Time), `wapp_campaign_name` and `wapp_campaign_date`; everything else in EnquiryService's WhatsApp profile is
     * optional. Origin, current origin and source are WHATSAPP; the enquiry type defaults to DIGITAL.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(array $data, ?User $actor = null): Enquiry
    {
        $actor ??= backpack_user();
        $enquiryData = $this->enquiries->validateFor(EnquiryService::PROFILE_WHATSAPP, $data);   // DEC-180
        $this->vehicleNames($enquiryData);
        $enquiryData['enquiry_type'] = filled($enquiryData['enquiry_type'] ?? null) ? $enquiryData['enquiry_type'] : 'DIGITAL';
        $enquiryData['origin'] = self::ORIGIN;
        $enquiryData['current_origin'] = self::ORIGIN;
        $enquiryData['source_code'] = self::ORIGIN;
        $enquiryData['enquiry_date'] = $enquiryData['lead_datetime'];
        $enquiryData['is_active'] = 1;
        $enquiryData['created_by'] = $actor?->id;
        $enquiryData['updated_by'] = $actor?->id;

        return DB::transaction(function () use ($enquiryData): Enquiry {
            $enquiry = $this->enquiries->create($enquiryData);
            $enquiry->recordEvent('CREATED', 'WhatsApp campaign enquiry created', ['campaign' => $enquiryData['wapp_campaign_name']]);
            app(BusinessNotifier::class)->enquiryCreated($enquiry, 'WhatsApp campaign');   // DEC-214 S1

            return $enquiry;
        });
    }

    /**
     * Push a new WhatsApp campaign enquiry with only what a campaign reply gives (DEC-271): the campaign id, the
     * customer's mobile and name. Everything else is optional in `$optional` — any field of the WhatsApp profile, or the
     * short names in CAMPAIGN_ALIASES (`segment`, `model`, `variant`, `color`, `campaign_name`, `campaign_date`,
     * `pincode` …). Defaults: Lead Date & Time and campaign date = now; campaign name = the campaign id. The mobile
     * may carry +91 / 0 / spaces (stored as 10 digits). Then exactly create(): same validation, timeline and notification.
     *
     * Duplicate-aware (WhatsApp MOM point 4, DEC-291 phase 2): when the mobile already has an **open** enquiry — any
     * source; a lost / dropped / delivered one does not count (DEC-362) — that enquiry is returned instead of opening a second one, and the reply is put on its timeline
     * (`WHATSAPP_INBOUND`, with the campaign). `$reuseExisting = false` opens a new one regardless (data loads, tests).
     *
     *   $e = app(WhatsappEnquiryService::class)->createCampaignEnquiry('CMP-2026-118', '+91 98765 43210', 'Ravi Kumar',
     *       ['segment' => 'PV', 'model' => 'THAR-ROXX', 'campaign_name' => 'Diwali PV', 'pincode' => '334001']);
     *
     * @param  array<string, mixed>  $optional
     *
     * @throws ValidationException missing / invalid campaign id, mobile or name, or an invalid optional field
     */
    public function createCampaignEnquiry(string $campaignId, string $mobile, string $name, array $optional = [], ?User $actor = null, bool $reuseExisting = true): Enquiry
    {
        $required = Validator::make(
            ['wapp_campaign_id' => trim($campaignId), 'mobile' => self::normaliseMobile($mobile), 'name' => trim($name)],
            ['wapp_campaign_id' => 'required|string|max:50|regex:/^[A-Za-z0-9._:\-\/]+$/', 'mobile' => 'required|digits:10', 'name' => 'required|string|max:100'],
            [],
            ['wapp_campaign_id' => 'campaign id', 'mobile' => 'customer mobile', 'name' => 'customer name'],
        )->validate();

        if ($reuseExisting && ($existing = $this->existingForMobile($required['mobile']))) {
            app(ChatService::class)->event($existing, 'WHATSAPP_INBOUND', 'WhatsApp campaign reply ('.$required['wapp_campaign_id'].') — the number already had this enquiry',
                ['campaign' => $required['wapp_campaign_id']], $actor?->id);

            return $existing;
        }

        $data = [];
        foreach ($optional as $key => $value) {
            $data[self::CAMPAIGN_ALIASES[$key] ?? $key] = $value;
        }
        if (isset($data['alternate_mobile']) && is_string($data['alternate_mobile']) && $data['alternate_mobile'] !== '') {
            $data['alternate_mobile'] = self::normaliseMobile($data['alternate_mobile']);
        }
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $data = $required + array_filter($data, fn ($v) => $v !== null && $v !== '') + [
            'lead_datetime' => $now,
            'wapp_campaign_date' => $now,
            'wapp_campaign_name' => $required['wapp_campaign_id'],
        ];

        return $this->create($data, $actor);
    }

    /**
     * The newest **open** enquiry of a mobile, whatever its source (virtual, master, quick / long, WhatsApp …), or null —
     * the one rule behind "one enquiry per customer number" (WhatsApp MOM point 4). Open = active and the stage not
     * Lost / Dropped / Delivered (DEC-356): a customer who comes back after a lost, dropped or delivered enquiry gets a
     * fresh one, never the old one (DEC-362, meeting 05-12). Outside the user's data scope on purpose: a duplicate
     * check must see every enquiry.
     *
     *   $existing = app(WhatsappEnquiryService::class)->existingForMobile('+91 98765 43210');
     */
    public function existingForMobile(string $mobile): ?Enquiry
    {
        $mobile = self::normaliseMobile($mobile);

        return $mobile === '' ? null : $this->openQuery($mobile)->orderByDesc('id')->first();
    }

    /**
     * Whether an enquiry is still open — active and not Lost / Dropped / Delivered (DEC-356 / DEC-362); a booked one is open.
     *
     *   if (! app(WhatsappEnquiryService::class)->isOpen($enquiry)) { … open a fresh one … }
     */
    public function isOpen(Enquiry $enquiry): bool
    {
        return (int) $enquiry->getAttribute('is_active') === 1 && $enquiry->getAttribute('deleted_at') === null
            && ! in_array(strtolower(trim((string) $enquiry->getAttribute('stage'))), array_map('strtolower', self::OPEN_EXCLUDED_STAGES), true);
    }

    /**
     * Open enquiries of a 10-digit mobile, outside every scope (the DEC-356 rule in one place).
     *
     * @return Builder<Enquiry>
     */
    private function openQuery(string $mobile): Builder
    {
        $excluded = array_map('strtolower', self::OPEN_EXCLUDED_STAGES);

        return Enquiry::withoutGlobalScopes()->whereNull('deleted_at')->where('mobile', $mobile)->where('is_active', 1)
            ->where(fn (Builder $q) => $q->whereNull('stage')->orWhereRaw('LOWER(stage) NOT IN ('.implode(',', array_fill(0, count($excluded), '?')).')', $excluded));
    }

    /**
     * Does this mobile have an open enquiry in any segment, and an active WhatsApp conversation? (DEC-356, WhatsApp
     * meeting 05-12: the direct function the WhatsApp module calls before it opens or links an enquiry.)
     *
     * - Open = active (`is_active` 1) and the stage is not one of `OPEN_EXCLUDED_STAGES` (Lost / Dropped / Delivered),
     *   so a booked enquiry is still open. Outside the user's data scope on purpose, like `existingForMobile()`.
     * - One row per segment: the newest open enquiry of that segment; owners are employee codes.
     * - Conversation: the newest WhatsApp conversation of the number (any account) and whether its 24-hour window is open.
     *
     *   $check = app(WhatsappEnquiryService::class)->openForMobile('+91 98765 43210');
     *   if ($check['has_open']) { $ref = $check['enquiries'][0]['ref']; }   // e.g. 'XENQ-1042'
     *
     * @return array{mobile: string, has_open: bool,
     *     enquiries: list<array{ref: string, id: int, segment_code: ?string, stage: ?string, consultant_code: ?string,
     *         cre_code: ?string, crm_code: ?string, created_at: ?string}>,
     *     conversation: array{code: string, account_code: string, last_inbound_at: ?string, window_open: bool,
     *         window_ends_at: ?string, enquiry_ref: ?string}|null}
     */
    public function openForMobile(string $mobile): array
    {
        $mobile = self::normaliseMobile($mobile);
        if ($mobile === '') {
            return ['mobile' => '', 'has_open' => false, 'enquiries' => [], 'conversation' => null];
        }

        $enquiries = $this->openQuery($mobile)
            ->orderByDesc('id')
            ->get(['id', 'segment_code', 'stage', 'x8_sc_code', 'assigned_cre_code', 'assigned_crm_code', 'created_at'])
            ->unique(fn (Enquiry $e) => (string) $e->getAttribute('segment_code'))
            ->map(fn (Enquiry $e) => [
                'ref' => $this->references->toReference((int) $e->id),
                'id' => (int) $e->id,
                'segment_code' => $e->getAttribute('segment_code') ?: null,
                'stage' => $e->getAttribute('stage') ?: null,
                'consultant_code' => $e->getAttribute('x8_sc_code') ?: null,
                'cre_code' => $e->getAttribute('assigned_cre_code') ?: null,
                'crm_code' => $e->getAttribute('assigned_crm_code') ?: null,
                'created_at' => $e->getAttribute('created_at')?->format('Y-m-d H:i:s'),
            ])->values()->all();

        $conversation = WabaConversation::query()->whereIn('phone', ['91'.$mobile, $mobile])
            ->orderByDesc('last_message_at')->orderByDesc('id')->first();

        return [
            'mobile' => $mobile,
            'has_open' => $enquiries !== [],
            'enquiries' => $enquiries,
            'conversation' => $conversation === null ? null : [
                'code' => (string) $conversation->code,
                'account_code' => (string) $conversation->account_code,
                'last_inbound_at' => $conversation->last_inbound_at?->format('Y-m-d H:i:s'),
                'window_open' => $conversation->windowOpen(),
                'window_ends_at' => $conversation->windowEndsAt()?->format('Y-m-d H:i:s'),
                'enquiry_ref' => $conversation->enquiry_ref ?: null,
            ],
        ];
    }

    /** A mobile as 10 digits: spaces, dashes, +91, 91 or a leading 0 removed ('+91 98765-43210' → '9876543210'). */
    public static function normaliseMobile(string $mobile): string
    {
        $digits = preg_replace('/\D+/', '', $mobile) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }

        return $digits;
    }

    /**
     * Edit a WhatsApp campaign enquiry: only the fields given are validated and written (same rules as create; the
     * required ones cannot be blanked). Origin and source never change; assignment, follow-ups and status have their
     * own functions.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException not a WhatsApp campaign enquiry, or invalid values
     */
    public function update(Enquiry $enquiry, array $data, ?User $actor = null): Enquiry
    {
        $this->assertWhatsapp($enquiry);
        $actor ??= backpack_user();
        $enquiryData = $this->enquiries->validateFor(EnquiryService::PROFILE_WHATSAPP_EDIT, $data, $enquiry);   // DEC-180
        $this->vehicleNames($enquiryData);
        if ($enquiryData === []) {
            return $enquiry;
        }
        $enquiryData['updated_by'] = $actor?->id;

        return DB::transaction(function () use ($enquiry, $enquiryData): Enquiry {
            $this->enquiries->update($enquiry, $enquiryData);
            $enquiry->recordEvent('UPDATED', 'Enquiry updated', ['fields' => array_keys($enquiryData)]);

            return $enquiry;
        });
    }

    /**
     * Assign (or, with a null code, unassign) the enquiry's FSC, CRE or CRM. The code is an active employee's code.
     * FSC → `x8_sc_code` + `x8_sc_mile_id` + `x8_enq_assign_date`; CRE / CRM → `assigned_{role}_code` + `_at`.
     *
     * @throws ValidationException not a WhatsApp campaign enquiry, unknown role, or no active employee with that code
     */
    public function assign(Enquiry $enquiry, string $role, ?string $employeeCode, ?User $actor = null): Enquiry
    {
        $this->assertWhatsapp($enquiry);
        $role = $this->role($role);
        $employee = null;
        if ($employeeCode !== null && trim($employeeCode) !== '') {
            $employee = Employee::query()->where('code', trim($employeeCode))->where('employment_status', 'active')->first();
            if (! $employee) {
                throw ValidationException::withMessages(['emp_code' => __('sales.enquiry_service.no_active_employee', ['code' => $employeeCode])]);
            }
        }
        $code = $employee?->getAttribute('code');
        $changes = match ($role) {
            self::ROLE_FSC => ['x8_sc_code' => $code, 'x8_sc_mile_id' => $employee?->getAttribute('mile_id'), 'x8_enq_assign_date' => $code ? now() : null],
            self::ROLE_CRE => ['assigned_cre_code' => $code, 'assigned_cre_at' => $code ? now() : null],
            default => ['assigned_crm_code' => $code, 'assigned_crm_at' => $code ? now() : null],   // CRM (role() allows only the three)
        };
        $changes['updated_by'] = ($actor ?? backpack_user())?->id;
        $previousCode = (string) $enquiry->getAttribute(array_key_first($changes));
        $this->enquiries->update($enquiry, $changes);
        $enquiry->recordEvent('UPDATED', $code ? "{$role} assigned: {$code}" : "{$role} unassigned", ['role' => $role, 'emp_code' => $code]);
        if ($code) {
            app(BusinessNotifier::class)->enquiryAssigned($enquiry, $role, (string) $code, $previousCode);   // DEC-214 S2
        }

        return $enquiry;
    }

    /**
     * Record a follow-up by the FSC, CRE or CRM.
     *
     * - FSC / CRM → a row in `xlr8_crm_enquiries_fup` (`fup_role` = FSC / CRM): `remarks` (required), `followup_type`,
     *   `followup_status`, `comments`, `call_duration`, `next_followup_date`. The enquiry's follow-up summary (count,
     *   first / recent / next dates, type, first remarks) is updated.
     * - CRE → a row in `xlr8_cre_enquiry_fup`: `cre_enq_stage`, `cre_customer_stage`, `cre_fup_remarks` (at least one),
     *   `cre_next_fup_date`, `cre_fup_call_duration`; the enquiry's `cre_fup_count` follows.
     *
     * The planned date is the previous follow-up's next date (else now); the deviation stage compares it with today.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function addFollowUp(Enquiry $enquiry, string $role, array $data, ?User $actor = null): EnquiryFollowup|CreFollowup
    {
        $this->assertWhatsapp($enquiry);
        $role = $this->role($role);
        $actor ??= backpack_user();
        if ($role === self::ROLE_CRE) {
            $this->validate($data, [
                'cre_enq_stage' => 'nullable|string|max:50|required_without_all:cre_customer_stage,cre_fup_remarks',
                'cre_customer_stage' => 'nullable|string|max:50', 'cre_fup_remarks' => 'nullable|string|max:255',
                'cre_next_fup_date' => 'nullable|date', 'cre_fup_call_duration' => 'nullable|string|max:20',
            ]);

            return DB::transaction(fn () => $this->followups->recordCre($enquiry, $data, $actor));
        }

        $v = $this->validate($data, [
            'remarks' => 'required|string|max:1000', 'followup_type' => 'nullable|string|max:50', 'followup_status' => 'nullable|string|max:100',
            'comments' => 'nullable|string|max:1000', 'call_duration' => 'nullable|string|max:20', 'next_followup_date' => 'nullable|date',
        ]);

        return DB::transaction(fn (): EnquiryFollowup => $this->followups->recordFollowUp($enquiry, $role, $v, $actor));
    }

    /**
     * Move the enquiry to a stage of the `ENQ_STAGE` list (code `LOST` or label `Lost`; stored as the label).
     * Lost / Dropped need `lost_reason` (a `LOST_REASON` code; `lost_sub_reason`, `lost_detail_reason`, `lost_remarks`
     * optional). Postponed needs `next_followup_date` (today or later). Any other stage clears the lost fields.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function updateStatus(Enquiry $enquiry, string $stage, array $data = [], ?User $actor = null): Enquiry
    {
        $this->assertWhatsapp($enquiry);
        $stages = collect(OrgService::keywordValueByCode('ENQ_STAGE'))->pluck('value', 'code')->mapWithKeys(fn ($v, $c) => [strtoupper((string) $c) => (string) $v])->all();
        $label = $stages[strtoupper(trim($stage))] ?? (in_array(trim($stage), $stages, true) ? trim($stage) : null);
        if ($label === null) {
            throw ValidationException::withMessages(['stage' => __('sales.enquiry_service.unknown_stage', ['stage' => $stage])]);
        }
        $isLost = in_array($label, self::LOST_STAGES, true);
        $reasons = collect(OrgService::keywordValueByCode('LOST_REASON'))->pluck('code')->map(fn ($c) => (string) $c)->all();
        $v = $this->validate($data, [
            'lost_reason' => [$isLost ? 'required' : 'nullable', 'string', Rule::in($reasons)],
            'lost_sub_reason' => 'nullable|string|max:100', 'lost_detail_reason' => 'nullable|string|max:100', 'lost_remarks' => 'nullable|string|max:100',
            'next_followup_date' => [$label === 'Postponed' ? 'required' : 'nullable', 'date', 'after_or_equal:today'],
        ]);
        $previous = (string) $enquiry->getAttribute('stage');
        $changes = ['stage' => $label, 'updated_by' => ($actor ?? backpack_user())?->id];
        $changes += $isLost
            ? ['lost_reason' => $v['lost_reason'], 'lost_sub_reason' => $v['lost_sub_reason'] ?? null, 'lost_detail_reason' => $v['lost_detail_reason'] ?? null, 'lost_remarks' => $v['lost_remarks'] ?? null]
            : ['lost_reason' => null, 'lost_sub_reason' => null, 'lost_detail_reason' => null, 'lost_remarks' => null];
        if (! empty($v['next_followup_date'])) {
            $changes['next_planned_followup_date'] = Carbon::parse($v['next_followup_date'])->format('Y-m-d H:i:s');
        }
        $this->enquiries->update($enquiry, $changes);
        $enquiry->recordEvent('STATUS_CHANGED', "Stage: {$previous} → {$label}", ['from' => $previous, 'to' => $label, 'lost_reason' => $changes['lost_reason']]);
        if ($isLost && ! in_array($previous, self::LOST_STAGES, true)) {
            app(BusinessNotifier::class)->enquiryLost($enquiry);   // DEC-214 S5
        }

        return $enquiry;
    }

    /**
     * The WhatsApp campaign enquiries (current origin WHATSAPP, active), newest first, in the caller's data scope.
     *
     * @return Builder<Enquiry>
     */
    public function whatsappQuery(): Builder
    {
        return Enquiry::query()->whatsapp()->orderByRaw('COALESCE(lead_datetime, created_at) DESC')->orderByDesc('id');
    }

    /**
     * One page of the "WhatsApp Campaign Enquiries" listing (the dev/admin columns), in the caller's data scope.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function whatsappList(int $offset = 0, int $limit = 50): array
    {
        $total = (clone $this->whatsappQuery())->count();
        $enquiries = $this->whatsappQuery()->skip(max(0, $offset))->take(min(500, max(1, $limit)))->get();
        $codes = $enquiries->pluck('x8_sc_code')->filter()->unique()->values()->all();
        $employees = $codes === [] ? collect() : Employee::query()->whereIn('code', $codes)->get(['code', 'primary_branch_code', 'primary_loc_code'])->keyBy('code');
        $rows = [];
        foreach ($enquiries as $e) {
            $emp = $employees->get((string) $e->getAttribute('x8_sc_code'));
            $created = $e->getAttribute('lead_datetime') ?: $e->getAttribute('created_at');   // Lead Date & Time
            $rows[] = [
                'enquiry_id' => (int) $e->id,
                'enquiry_no' => $this->references->toReference((int) $e->id),
                'lead_datetime' => $created ? Carbon::parse($created)->format('Y-m-d H:i') : null,
                'campaign_id' => (string) $e->getAttribute('wapp_campaign_id'),   // DEC-271
                'campaign_name' => (string) $e->getAttribute('wapp_campaign_name'),
                'campaign_date' => $e->getAttribute('wapp_campaign_date') ? Carbon::parse($e->getAttribute('wapp_campaign_date'))->toDateString() : null,
                'campaign_segment' => (string) $e->getAttribute('wapp_campaign_segment'),
                'campaign_model' => (string) $e->getAttribute('wapp_campaign_model'),
                'customer_name' => (string) $e->getAttribute('name'),
                'customer_mobile' => (string) $e->getAttribute('mobile'),
                'model' => (string) ($e->getAttribute('model') ?: ($e->getAttribute('model_code') ? OrgService::modelName((string) $e->getAttribute('model_code')) : '')),
                'variant' => (string) ($e->getAttribute('variant') ?: ($e->getAttribute('variant_code') ? OrgService::variantName((string) $e->getAttribute('variant_code')) : '')),
                'pincode' => (string) $e->getAttribute('zipcode'),
                'vpo' => (string) $e->getAttribute('vpo'),
                'tehsil' => (string) $e->getAttribute('tehsil'),
                'district' => (string) $e->getAttribute('district'),
                'x8_sc_code' => (string) $e->getAttribute('x8_sc_code'),
                'x8_sc_mile_id' => (string) $e->getAttribute('x8_sc_mile_id'),
                'x8_sc_branch' => $emp && $emp->getAttribute('primary_branch_code') ? OrgService::branchName((string) $emp->getAttribute('primary_branch_code')) : '',
                'x8_sc_location' => $emp && $emp->getAttribute('primary_loc_code') ? OrgService::locationName((string) $emp->getAttribute('primary_loc_code')) : '',
                'oem_enquiry_no' => (string) ($e->getAttribute('enquiry_no') ?? ''),
            ];
        }

        return ['rows' => $rows, 'total' => $total];
    }

    // ─── Saved enquiry filters = campaign audiences (owner 10-10; the filters are kept on the Enquiry Filter page) ───

    /**
     * The saved enquiry filters (the campaign audiences), newest first: `id`, `name`, `filters`, `created_by`,
     * `created_at`.
     *
     *   $wa->savedFilters();   // [['id' => 12, 'name' => 'Diwali PV Jaipur', 'filters' => [...], …], …]
     *
     * @return list<array{id: int, name: string, filters: array<string, mixed>, created_by: string, created_by_id: int, created_at: ?string}>
     *
     * @throws AuthorizationException when `$as` holds neither sls.wcmp.broadcast nor sls.wcmp.mg
     */
    public function savedFilters(?User $as = null): array
    {
        $this->authorizeAudience($as);

        return $this->audience->saved();
    }

    /** savedFilters() as JSON text: `[{"id":12,"name":"Diwali PV Jaipur",…}, …]`. */
    public function savedFiltersJson(?User $as = null): string
    {
        return (string) json_encode($this->savedFilters($as), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * The customers of a saved filter (by id or name) as name + mobile — what a WhatsApp blast needs. Every matching
     * enquiry, whatever the caller's data scope, de-duplicated by mobile (the newest enquiry's name wins); enquiries
     * without a mobile are left out.
     *
     *   $wa->contactsForSavedFilter('Diwali PV Jaipur');
     *   // ['filter' => ['id' => 12, 'name' => 'Diwali PV Jaipur'], 'count' => 2, 'contacts' => [['name' => 'Amit Jain', 'mobile' => '9876543210'], …]]
     *
     * @return array{filter: array{id: int, name: string}, count: int, contacts: list<array{name: string, mobile: string}>}
     *
     * @throws ModelNotFoundException no active saved filter with that id / name
     * @throws AuthorizationException `$as` holds neither sls.wcmp.broadcast nor sls.wcmp.mg
     */
    public function contactsForSavedFilter(int|string $idOrName, ?User $as = null): array
    {
        $this->authorizeAudience($as);
        $filter = $this->audience->savedFilter($idOrName);
        $contacts = [];
        $this->audience->eachForSaved($filter, function (array $rows) use (&$contacts): void {
            foreach ($rows as $row) {
                $mobile = preg_replace('/\D+/', '', (string) $row['customer_mobile']) ?? '';
                if ($mobile !== '' && ! isset($contacts[$mobile])) {
                    $contacts[$mobile] = ['name' => (string) $row['customer_name'], 'mobile' => $mobile];
                }
            }
        });

        return ['filter' => ['id' => $filter->id, 'name' => $filter->name], 'count' => count($contacts), 'contacts' => array_values($contacts)];
    }

    /** contactsForSavedFilter() as JSON text. */
    public function contactsJsonForSavedFilter(int|string $idOrName, ?User $as = null): string
    {
        return (string) json_encode($this->contactsForSavedFilter($idOrName, $as), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * The full audience of a saved filter (every matching enquiry with all the audience fields — segment … assigned
     * CRE / CRM, customer name / email / mobile), whatever the caller's data scope. Same as
     * EnquiryAudienceService::forSaved() (same row shape).
     *
     * @return array{filter: array{id: int, name: string, filters: array<string, mixed>}, count: int, rows: list<array<string, mixed>>}
     */
    public function audienceForSavedFilter(int|string $idOrName, ?User $as = null): array
    {
        return $this->audience->forSaved($idOrName, $as);
    }

    /** A person reading audiences needs sls.wcmp.broadcast or sls.wcmp.mg; trusted code (jobs) passes no user. */
    private function authorizeAudience(?User $as): void
    {
        if ($as !== null && ! $this->audience->canSee($as)) {
            throw new AuthorizationException('You do not have permission to fetch campaign audiences.');
        }
    }

    /** Whether the enquiry is a WhatsApp campaign enquiry (the only kind this service changes). */
    public function isWhatsapp(Enquiry $enquiry): bool
    {
        return strtoupper((string) $enquiry->getAttribute('current_origin')) === self::ORIGIN;
    }

    /** @throws ValidationException when the enquiry is not a WhatsApp campaign enquiry */
    private function assertWhatsapp(Enquiry $enquiry): void
    {
        if (! $this->isWhatsapp($enquiry)) {
            throw ValidationException::withMessages(['enquiry' => __('sales.enquiry_service.not_whatsapp', ['ref' => $this->references->toReference((int) $enquiry->id)])]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validate(array $data, array $rules): array
    {
        return Validator::make($data, $rules)->validate();
    }

    /**
     * Segment / model / variant / colour names from their codes.
     *
     * @param  array<string, mixed>  $validated
     */
    private function vehicleNames(array &$validated): void
    {
        if (! empty($validated['segment_code'])) {
            $validated['segment'] = OrgService::segments()[$validated['segment_code']] ?? null;
        }
        if (! empty($validated['segment_code']) && ! empty($validated['model_code'])) {
            $validated['model'] = OrgService::models($validated['segment_code'])[$validated['model_code']] ?? null;
        }
        if (! empty($validated['model_code']) && ! empty($validated['variant_code'])) {
            $validated['variant'] = OrgService::variants($validated['model_code'])[$validated['variant_code']]['name'] ?? null;
        }
        if (! empty($validated['variant_code']) && ! empty($validated['color_code'])) {
            $validated['color'] = OrgService::colors($validated['variant_code'])[$validated['color_code']] ?? null;
        }
    }

    /** @throws ValidationException */
    private function role(string $role): string
    {
        $role = strtoupper(trim($role));
        if (! in_array($role, self::ROLES, true)) {
            throw ValidationException::withMessages(['role' => __('sales.enquiry_service.unknown_role', ['role' => $role])]);
        }

        return $role;
    }
}
