<?php

declare(strict_types=1);

namespace App\Services\Sales\Enquiry;

use App\Models\CRM\CreFollowup;
use App\Models\CRM\Enquiry;
use App\Models\CRM\EnquiryFollowup;
use App\Models\CRM\FinanceExchangeFollowup;
use App\Models\User;
use App\Services\EnquiryReferenceService;
use Illuminate\Support\Carbon;

/**
 * The enquiry follow-up records — the only writer of `xlr8_cre_enquiry_fup` (CRE follow-ups),
 * `xlr8_crm_enquiries_fup` (FSC / CRM follow-ups) and `xlr8_finexch_fup` (finance / exchange remarks), DEC-177. The
 * enquiry form, the finance / exchange pages and the WhatsApp campaign functions call it; the enquiry's own counters
 * and follow-up summary go through `EnquiryService`.
 *
 *   $fups = app(EnquiryFollowupService::class);
 *   $fups->recordCre($enquiry, ['cre_enq_stage' => 'HOT', 'cre_fup_remarks' => 'Called', 'cre_next_fup_date' => '2026-10-20']);
 *   $fups->addRemark($fups->financeKey($enquiry), EnquiryFollowupService::REMARK_EXCHANGE, 'Valuation done', $userId);
 */
class EnquiryFollowupService
{
    /** Remark type of a finance follow-up. */
    public const REMARK_FINANCE = 1;

    /** Remark type of an exchange follow-up. */
    public const REMARK_EXCHANGE = 2;

    /** Inject `EnquiryReferenceService` and `EnquiryService`. */
    public function __construct(
        private readonly EnquiryReferenceService $references,
        private readonly EnquiryService $enquiries,
    ) {}

    /**
     * The rules of a CRE follow-up in the enquiry form (on edit the customer stage is required, and the next date unless
     * the stage is LOST / DROPPED).
     *
     * @return array<string, list<string>|string>
     */
    public function creFormRules(bool $isEdit): array
    {
        return [
            'cre_enq_stage' => 'nullable|string|max:50',
            'cre_customer_stage' => $isEdit ? 'required|string|max:50' : 'nullable|string|max:50',
            'cre_next_fup_date' => $isEdit ? 'required_unless:cre_enq_stage,LOST,DROPPED|nullable|date' : 'nullable|date',
            'cre_fup_remarks' => 'nullable|string|max:255',
            'cre_fup_deviation_stage' => 'nullable|string|max:50',
            'cre_fup_call_duration' => 'nullable|string|max:20',
        ];
    }

    /** Whether the input carries a CRE follow-up (a stage or a remark). */
    public function hasCre(array $input): bool
    {
        return filled($input['cre_enq_stage'] ?? null) || filled($input['cre_customer_stage'] ?? null) || filled($input['cre_fup_remarks'] ?? null);
    }

    /**
     * Record a CRE follow-up: the legacy OPEN_FOLLOW_UP placeholder is removed for good (BT-005), the count continues,
     * the planned date is the previous follow-up's next date (else now), the deviation compares it with today; the
     * enquiry's `cre_fup_count` follows and the timeline gets the entry.
     *
     * @param  array<string, mixed>  $data  cre_enq_stage, cre_customer_stage, cre_fup_remarks, cre_next_fup_date, cre_fup_call_duration
     */
    public function recordCre(Enquiry $enquiry, array $data, ?User $actor = null): CreFollowup
    {
        $actor ??= backpack_user();
        $x8EnqNo = (string) $this->references->fromReference($enquiry->id);
        $keys = [$x8EnqNo, 'XENQ-'.$x8EnqNo];
        CreFollowup::withTrashed()->whereIn('x8_enq_no', $keys)->where('cre_fup_deviation_stage', 'OPEN_FOLLOW_UP')->forceDelete();
        $last = CreFollowup::withTrashed()->whereIn('x8_enq_no', $keys)->orderByDesc('id')->toBase()->first();
        $count = $last ? (int) $last->cre_fup_count + 1 : 1;
        $now = Carbon::now('Asia/Kolkata');
        $planned = ($last && $last->cre_next_fup_date) ? Carbon::parse($last->cre_next_fup_date, 'Asia/Kolkata') : $now;

        $fup = new CreFollowup;
        $fup->forceFill([
            'enquiry_no' => $enquiry->getAttribute('oem_enquiry_no') ?? $enquiry->getAttribute('enquiry_no'),
            'quick_enquiry_no' => $enquiry->getAttribute('quick_enquiry_no'),
            'x8_enq_no' => $x8EnqNo,
            'enquiry_id' => $enquiry->id,   // indexed link (BT-111)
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
        $this->enquiries->update($enquiry, ['cre_fup_count' => $count]);
        $enquiry->recordEvent('UPDATED', "CRE follow-up #{$count}", ['role' => 'CRE', 'next' => $fup->getAttribute('cre_next_fup_date')], $data['cre_fup_remarks'] ?? null);

        return $fup;
    }

    /**
     * Record an FSC / CRM follow-up (`fup_role`) and update the enquiry's follow-up summary (count, first / recent / next
     * dates, type, first remark).
     *
     * @param  array{remarks: string, followup_type?: ?string, followup_status?: ?string, comments?: ?string, call_duration?: ?string, next_followup_date?: ?string}  $data
     */
    public function recordFollowUp(Enquiry $enquiry, string $role, array $data, ?User $actor = null): EnquiryFollowup
    {
        $actor ??= backpack_user();
        $now = Carbon::now('Asia/Kolkata');
        $planned = $enquiry->getAttribute('next_planned_followup_date') ? Carbon::parse($enquiry->getAttribute('next_planned_followup_date')) : $now;
        $next = ! empty($data['next_followup_date']) ? Carbon::parse($data['next_followup_date'])->format('Y-m-d H:i:s') : null;
        $enquiryNo = (string) ($enquiry->getAttribute('enquiry_no') ?: $this->references->toReference((int) $enquiry->id));
        $code = $role === 'CRM' ? $enquiry->getAttribute('assigned_crm_code') : $enquiry->getAttribute('x8_sc_code');

        $fup = new EnquiryFollowup;
        $fup->forceFill([
            'enquiry_no' => $enquiryNo, 'fup_role' => $role, 'sc_code' => $code,
            'sc_mile_id' => $role === 'FSC' ? $enquiry->getAttribute('x8_sc_mile_id') : null,
            'followup_type' => $data['followup_type'] ?? null, 'remark_type' => $role,
            'planned_followup_date' => $planned->format('Y-m-d H:i:s'), 'actual_followup_date' => $now->format('Y-m-d H:i:s'),
            'followup_status' => $data['followup_status'] ?? null, 'call_duration' => $data['call_duration'] ?? null,
            'remarks' => $data['remarks'], 'comments' => $data['comments'] ?? null,
            'enquiry_date' => $enquiry->getAttribute('enquiry_date'), 'enquiry_type' => $enquiry->getAttribute('enquiry_type'),
            'enquiry_source' => $enquiry->getAttribute('source_code'), 'enquiry_sub_source' => $enquiry->getAttribute('sub_source'),
            'enquiry_status' => $enquiry->getAttribute('stage'), 'purchase_type' => $enquiry->getAttribute('purchase_type'),
            'deviation_stage' => $this->deviation($planned, $now), 'customer_name' => $enquiry->getAttribute('name'),
            'customer_phone' => $enquiry->getAttribute('mobile'), 'dealer_location' => $enquiry->getAttribute('dealer_location'),
            'is_active' => 1, 'created_by' => $actor?->id,
        ])->save();

        $summary = [
            'fup_count' => (int) $enquiry->getAttribute('fup_count') + 1,
            'followup_type' => $data['followup_type'] ?? $enquiry->getAttribute('followup_type'),
            'recent_planned_followup_date' => $planned->format('Y-m-d H:i:s'),
            'recent_actual_followup_date' => $now->format('Y-m-d H:i:s'),
            'next_planned_followup_date' => $next,
            'updated_by' => $actor?->id,
        ];
        if (! $enquiry->getAttribute('first_actual_followup_date')) {
            // the column holds 50 characters: a longer first remark is cut, never a failed save (it used to be a 500)
            $summary += ['first_planned_followup_date' => $planned->format('Y-m-d H:i:s'), 'first_actual_followup_date' => $now->format('Y-m-d H:i:s'),
                'first_fup_remarks' => mb_substr((string) $data['remarks'], 0, 50)];
        }
        $this->enquiries->update($enquiry, $summary);
        $enquiry->recordEvent('UPDATED', "{$role} follow-up #{$summary['fup_count']}", ['role' => $role, 'next' => $next], $data['remarks']);

        return $fup;
    }

    /**
     * One follow-up row of the DMS export (the enquiry import's Follow Up sheet): saved unless an identical row (every
     * given column equal) is already there. Returns true when a row was added.
     *
     * @param  array<string, mixed>  $data  the `xlr8_crm_enquiries_fup` columns of the row (nulls compared as "is null")
     */
    public function importFollowUp(array $data): bool
    {
        $query = EnquiryFollowup::withoutGlobalScopes()->toBase();
        foreach ($data as $column => $value) {
            $value === null ? $query->whereNull($column) : $query->where($column, $value);
        }
        if ($query->exists()) {
            return false;
        }

        (new EnquiryFollowup)->forceFill($data + ['is_active' => 1])->save();

        return true;
    }

    /** The key an enquiry's finance / exchange remarks are filed under: its DMS / OEM number, else `XENQ-{id}`. */
    public function financeKey(Enquiry $enquiry): string
    {
        return (string) ($enquiry->getAttribute('enquiry_no') ?: $this->references->toReference((int) $enquiry->id));
    }

    /** Add the next numbered finance (1) or exchange (2) remark under an enquiry key. */
    public function addRemark(string $enqNo, int $remarkType, string $remarks, ?int $userId): FinanceExchangeFollowup
    {
        $last = FinanceExchangeFollowup::withTrashed()   // BT-005
            ->where('enq_no', $enqNo)->where('remark_type', $remarkType)->orderByDesc('id')->toBase()->first();

        $row = new FinanceExchangeFollowup;
        $row->forceFill([
            'enq_no' => $enqNo,
            'remark_type' => $remarkType,
            'fup_count' => $last ? $last->fup_count + 1 : 1,
            'remarks' => $remarks,
            'created_by' => $userId,
        ])->save();

        return $row;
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
}
