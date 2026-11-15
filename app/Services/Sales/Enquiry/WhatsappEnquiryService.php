<?php

declare(strict_types=1);

namespace App\Services\Sales\Enquiry;

use App\Models\Admin\Employee;
use App\Models\CRM\CreFollowup;
use App\Models\CRM\Enquiry;
use App\Models\CRM\EnquiryFollowup;
use App\Models\User;
use App\Services\EnquiryReferenceService;
use App\Services\OrgService;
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
 * Full guide with every use case: docs/whatsapp-enquiry-service.md.
 */
class WhatsappEnquiryService
{
    public const ROLE_FSC = 'FSC';

    public const ROLE_CRE = 'CRE';

    public const ROLE_CRM = 'CRM';

    public const ROLES = [self::ROLE_FSC, self::ROLE_CRE, self::ROLE_CRM];

    /** Stages that close an enquiry as lost and need a lost reason (owner 09-10). */
    public const LOST_STAGES = ['Lost', 'Dropped'];

    /** The origin of every enquiry this service handles (DEC-128). */
    public const ORIGIN = 'WHATSAPP';

    /** Date inputs stored as `Y-m-d H:i:s`. */
    private const DATE_FIELDS = ['wapp_campaign_date', 'lead_datetime'];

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

    public function __construct(
        private readonly EnquiryReferenceService $references,
        private readonly EnquiryAudienceService $audience,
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
     * `lead_datetime` (Lead Date & Time), `wapp_campaign_name` and `wapp_campaign_date`; everything else in rules() is
     * optional. Origin, current origin and source are WHATSAPP; the enquiry type defaults to DIGITAL.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(array $data, ?User $actor = null): Enquiry
    {
        $actor ??= backpack_user();
        $enquiryData = $this->prepare($this->validate($data, $this->rules(true)));
        $enquiryData += ['enquiry_type' => 'DIGITAL'];
        $enquiryData['origin'] = self::ORIGIN;
        $enquiryData['current_origin'] = self::ORIGIN;
        $enquiryData['source_code'] = self::ORIGIN;
        $enquiryData['enquiry_date'] = $enquiryData['lead_datetime'];
        $enquiryData['is_active'] = 1;
        $enquiryData['created_by'] = $actor?->id;
        $enquiryData['updated_by'] = $actor?->id;

        return DB::transaction(function () use ($enquiryData): Enquiry {
            $enquiry = Enquiry::create($enquiryData);
            $enquiry->recordEvent('CREATED', 'WhatsApp campaign enquiry created', ['campaign' => $enquiryData['wapp_campaign_name']]);

            return $enquiry;
        });
    }

    /**
     * Push a new WhatsApp campaign enquiry with only what a campaign reply gives (DEC-271): the campaign id, the
     * customer's mobile and name. Everything else is optional in `$optional` — any field create() accepts, or the
     * short names in CAMPAIGN_ALIASES (`segment`, `model`, `variant`, `color`, `campaign_name`, `campaign_date`,
     * `pincode` …). Defaults: Lead Date & Time and campaign date = now; campaign name = the campaign id. The mobile
     * may carry +91 / 0 / spaces (stored as 10 digits). Lands in "WhatsApp Campaign Enquiries" like create().
     *
     *   $e = app(WhatsappEnquiryService::class)->createCampaignEnquiry('CMP-2026-118', '+91 98765 43210', 'Ravi Kumar',
     *       ['segment' => 'PV', 'model' => 'MDL1', 'campaign_name' => 'Diwali PV', 'pincode' => '334001']);
     *
     * @param  array<string, mixed>  $optional
     *
     * @throws ValidationException missing / invalid campaign id, mobile or name, or an invalid optional field
     */
    public function createCampaignEnquiry(string $campaignId, string $mobile, string $name, array $optional = [], ?User $actor = null): Enquiry
    {
        $required = Validator::make(
            ['wapp_campaign_id' => trim($campaignId), 'mobile' => self::normaliseMobile($mobile), 'name' => trim($name)],
            ['wapp_campaign_id' => 'required|string|max:50|regex:/^[A-Za-z0-9._:\-\/]+$/', 'mobile' => 'required|digits:10', 'name' => 'required|string|max:100'],
            [],
            ['wapp_campaign_id' => 'campaign id', 'mobile' => 'customer mobile', 'name' => 'customer name'],
        )->validate();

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
        $rules = array_intersect_key($this->rules(false), $data);
        $enquiryData = $this->prepare($this->validate($data, $rules));
        if ($enquiryData === []) {
            return $enquiry;
        }
        $enquiryData['updated_by'] = $actor?->id;

        return DB::transaction(function () use ($enquiry, $enquiryData): Enquiry {
            $enquiry->update($enquiryData);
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
                throw ValidationException::withMessages(['employee_code' => __('sales.enquiry_service.no_active_employee', ['code' => $employeeCode])]);
            }
        }
        $code = $employee?->getAttribute('code');
        $changes = match ($role) {
            self::ROLE_FSC => ['x8_sc_code' => $code, 'x8_sc_mile_id' => $employee?->getAttribute('mile_id'), 'x8_enq_assign_date' => $code ? now() : null],
            self::ROLE_CRE => ['assigned_cre_code' => $code, 'assigned_cre_at' => $code ? now() : null],
            default => ['assigned_crm_code' => $code, 'assigned_crm_at' => $code ? now() : null],   // CRM (role() allows only the three)
        };
        $changes['updated_by'] = ($actor ?? backpack_user())?->id;
        $enquiry->update($changes);
        $enquiry->recordEvent('UPDATED', $code ? "{$role} assigned: {$code}" : "{$role} unassigned", ['role' => $role, 'employee_code' => $code]);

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
    public function addFollowUp(Enquiry $enquiry, string $role, array $data, ?User $actor = null): Model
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

            return DB::transaction(fn () => $this->creFollowUp($enquiry, $data, $actor));
        }

        $v = $this->validate($data, [
            'remarks' => 'required|string|max:1000', 'followup_type' => 'nullable|string|max:50', 'followup_status' => 'nullable|string|max:100',
            'comments' => 'nullable|string|max:1000', 'call_duration' => 'nullable|string|max:20', 'next_followup_date' => 'nullable|date',
        ]);

        return DB::transaction(function () use ($enquiry, $role, $v, $actor): EnquiryFollowup {
            $now = Carbon::now('Asia/Kolkata');
            $planned = $enquiry->getAttribute('next_planned_followup_date') ? Carbon::parse($enquiry->getAttribute('next_planned_followup_date')) : $now;
            $next = ! empty($v['next_followup_date']) ? Carbon::parse($v['next_followup_date'])->format('Y-m-d H:i:s') : null;
            $enquiryNo = (string) ($enquiry->getAttribute('enquiry_no') ?: $this->references->toReference((int) $enquiry->id));
            $code = $role === self::ROLE_CRM ? $enquiry->getAttribute('assigned_crm_code') : $enquiry->getAttribute('x8_sc_code');

            $fup = new EnquiryFollowup;
            $fup->forceFill([
                'enquiry_no' => $enquiryNo, 'fup_role' => $role, 'sc_code' => $code,
                'sc_mile_id' => $role === self::ROLE_FSC ? $enquiry->getAttribute('x8_sc_mile_id') : null,
                'followup_type' => $v['followup_type'] ?? null, 'remark_type' => $role,
                'planned_followup_date' => $planned->format('Y-m-d H:i:s'), 'actual_followup_date' => $now->format('Y-m-d H:i:s'),
                'followup_status' => $v['followup_status'] ?? null, 'call_duration' => $v['call_duration'] ?? null,
                'remarks' => $v['remarks'], 'comments' => $v['comments'] ?? null,
                'enquiry_date' => $enquiry->getAttribute('enquiry_date'), 'enquiry_type' => $enquiry->getAttribute('enquiry_type'),
                'enquiry_source' => $enquiry->getAttribute('source_code'), 'enquiry_sub_source' => $enquiry->getAttribute('sub_source'),
                'enquiry_status' => $enquiry->getAttribute('stage'), 'purchase_type' => $enquiry->getAttribute('purchase_type'),
                'deviation_stage' => $this->deviation($planned, $now), 'customer_name' => $enquiry->getAttribute('name'),
                'customer_phone' => $enquiry->getAttribute('mobile'), 'dealer_location' => $enquiry->getAttribute('dealer_location'),
                'is_active' => 1, 'created_by' => $actor?->id,
            ])->save();

            $summary = [
                'fup_count' => (int) $enquiry->getAttribute('fup_count') + 1,
                'followup_type' => $v['followup_type'] ?? $enquiry->getAttribute('followup_type'),
                'recent_planned_followup_date' => $planned->format('Y-m-d H:i:s'),
                'recent_actual_followup_date' => $now->format('Y-m-d H:i:s'),
                'next_planned_followup_date' => $next,
                'updated_by' => $actor?->id,
            ];
            if (! $enquiry->getAttribute('first_actual_followup_date')) {
                $summary += ['first_planned_followup_date' => $planned->format('Y-m-d H:i:s'), 'first_actual_followup_date' => $now->format('Y-m-d H:i:s'), 'first_fup_remarks' => $v['remarks']];
            }
            $enquiry->update($summary);
            $enquiry->recordEvent('UPDATED', "{$role} follow-up #{$summary['fup_count']}", ['role' => $role, 'next' => $next], $v['remarks']);

            return $fup;
        });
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
        $enquiry->update($changes);
        $enquiry->recordEvent('STATUS_CHANGED', "Stage: {$previous} → {$label}", ['from' => $previous, 'to' => $label, 'lost_reason' => $changes['lost_reason']]);

        return $enquiry;
    }

    /**
     * The field rules of a WhatsApp campaign enquiry (create: `mobile`, `lead_datetime`, `wapp_campaign_name`,
     * `wapp_campaign_date` required — owner 10-10; edit: the same fields, `sometimes`, so a given required field cannot
     * be blanked).
     *
     * @return array<string, mixed>
     */
    public function rules(bool $isCreate = true): array
    {
        $req = $isCreate ? 'required' : 'sometimes|required';

        return [
            'mobile' => $req.'|digits:10', 'lead_datetime' => $req.'|date', 'wapp_campaign_name' => $req.'|string|max:150',
            'wapp_campaign_date' => $req.'|date', 'name' => 'nullable|string|max:100',
            'wapp_campaign_id' => 'nullable|string|max:50|regex:/^[A-Za-z0-9._:\-\/]+$/', /* DEC-271 */
            'wapp_campaign_segment' => 'nullable|string|max:50', 'wapp_campaign_model' => 'nullable|string|max:150',
            'enquiry_type' => 'nullable|string|max:50', 'sub_source' => 'nullable|string|max:100',
            'alternate_mobile' => 'nullable|digits:10', 'email' => 'nullable|email|max:150', 'gender' => 'nullable|string|max:20',
            'zipcode' => 'nullable|string|max:10', 'vpo' => 'nullable|string|max:150', 'tehsil' => 'nullable|string|max:100',
            'district' => 'nullable|string|max:100', 'city' => 'nullable|string|max:100', 'territory' => 'nullable|string|max:100',
            'segment_code' => 'nullable|string|max:25', 'model_code' => 'nullable|string|max:25', 'variant_code' => 'nullable|string|max:40',
            'color_code' => 'nullable|string|max:40', 'purchase_type' => 'nullable|string|max:50', 'purchase_type_crm' => 'nullable|string|max:100',
            'fin_mode' => 'nullable|string|max:50', 'financier' => 'nullable|integer', 'cre_likely_purchase_days' => 'nullable|string|max:150',
            'dealer_branch' => 'nullable|string|max:25', 'dealer_location' => 'nullable|string|max:25', 'remarks' => 'nullable|string|max:1000',
        ];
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
     * EnquiryAudienceService::forSaved(); see enquiry-audience.md for the row shape.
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
     * Validated data → enquiry columns: vehicle names from their codes and dates as `Y-m-d H:i:s`.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function prepare(array $validated): array
    {
        $this->vehicleNames($validated);
        foreach (self::DATE_FIELDS as $field) {
            if (! empty($validated[$field])) {
                $validated[$field] = Carbon::parse($validated[$field])->format('Y-m-d H:i:s');
            }
        }

        return $validated;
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

    /**
     * Write a CRE follow-up (the enquiry form's CRE block, unchanged behaviour): removes the legacy OPEN_FOLLOW_UP
     * placeholder, continues the count, plans from the previous next date and records the deviation.
     *
     * @param  array<string, mixed>  $data
     */
    private function creFollowUp(Enquiry $enquiry, array $data, ?User $actor): CreFollowup
    {
        $x8EnqNo = (string) $this->references->fromReference($enquiry->id);
        $keys = [$x8EnqNo, 'XENQ-'.$x8EnqNo];
        // BT-005: a hard delete of every matching placeholder (soft-deleted ones too)
        CreFollowup::withTrashed()->whereIn('x8_enq_no', $keys)->where('cre_fup_deviation_stage', 'OPEN_FOLLOW_UP')->forceDelete();
        $last = CreFollowup::withTrashed()->whereIn('x8_enq_no', $keys)->orderByDesc('id')->toBase()->first();
        $count = $last ? (int) $last->cre_fup_count + 1 : 1;
        $now = Carbon::now('Asia/Kolkata');
        $planned = ($last && $last->cre_next_fup_date) ? Carbon::parse($last->cre_next_fup_date, 'Asia/Kolkata') : $now;

        $fup = new CreFollowup;
        $fup->forceFill([
            'enquiry_no' => $enquiry->getAttribute('oem_enquiry_no') ?? $enquiry->getAttribute('enquiry_no'),
            'quick_enquiry_no' => $enquiry->getAttribute('quick_enquiry_no') ?? $enquiry->getAttribute('oem_quick_enquiry_no'),
            'x8_enq_no' => $x8EnqNo,
            'cre_fup_count' => $count,
            'cre_planned_fup_date' => $planned->format('Y-m-d H:i:s'),
            'cre_actual_fup_date' => $now->format('Y-m-d H:i:s'),
            'cre_fup_deviation_stage' => $this->deviation($planned, $now),
            'cre_enq_stage' => $data['cre_enq_stage'] ?? null,
            'cre_customer_stage' => $data['cre_customer_stage'] ?? null,
            'cre_fup_remarks' => $data['cre_fup_remarks'] ?? null,
            'cre_fup_call_duration' => $data['cre_fup_call_duration'] ?? null,
            'cre_next_fup_date' => ! empty($data['cre_next_fup_date']) ? Carbon::parse($data['cre_next_fup_date'], 'Asia/Kolkata')->format('Y-m-d H:i:s') : null,
            'created_by' => $actor?->id,
        ])->save();
        $enquiry->update(['cre_fup_count' => $count]);
        $enquiry->recordEvent('UPDATED', "CRE follow-up #{$count}", ['role' => self::ROLE_CRE, 'next' => $fup->getAttribute('cre_next_fup_date')], $data['cre_fup_remarks'] ?? null);

        return $fup;
    }

    /** Deviation of the actual follow-up day from the planned day (the CRE screen's buckets). */
    private function deviation(Carbon $planned, Carbon $actual): string
    {
        $days = $planned->copy()->startOfDay()->diffInDays($actual->copy()->startOfDay(), false);

        return match (true) {
            $days < 0 => 'PREPONED_FOLLOW_UPS',
            $days == 0 => 'SAME_DAY',
            $days <= 2 => '1_AND_2_DAYS',
            $days <= 10 => '3_TO_10_DAYS',
            default => 'GREATER_THAN_10_DAYS',
        };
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
