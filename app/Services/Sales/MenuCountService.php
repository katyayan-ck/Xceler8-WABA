<?php

declare(strict_types=1);

namespace App\Services\Sales;

use App\Models\CRM\Campaign;
use App\Models\CRM\Enquiry;
use App\Models\CRM\OtfBooking;
use App\Models\CRM\Quotation;
use App\Models\CRM\TestDrive;
use App\Models\Module\Booking\Booking;
use App\Support\Facades\DataScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Cache;

/**
 * The counts shown as badges in the Sales / CRM menus (Sales team build, DEC-131). Moved out of `menu_items.blade.php`
 * and onto the models (DEC-093): every count follows the signed-in user's data scope (DEC-071), like the lists the
 * menu items open, and is cached for a minute per data scope.
 *
 * DEC-207 P-25: each count is still written as its own builder (the list's scopes), but the plain ones of one table are
 * read in a single scan (`countTogether()`, one `SUM(CASE WHEN … THEN 1 ELSE 0 END)` per count) — about 15 queries per
 * cache miss instead of about 55. Counts with joins run on their own.
 */
class MenuCountService
{
    private const TTL_SECONDS = 60;

    private const BOOKINGS = 'xlr8_booking_master';

    private const ENQUIRIES = 'xlr8_crm_enquiries';

    /** Purchase types counted as "not interested" in exchange. */
    private const NOT_EXCHANGE = ['First Time Buy', 'FIRST_TIME_BUY', 'Additional Buy', 'ADDITIONAL_BUY', 'No Consideration', 'NO_CONSIDERATION'];

    /**
     * Every menu count, keyed as the menu reads it (`$enqCounts['booking_otf']` …).
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        return Cache::remember('menu_enquiry_counts:'.DataScope::current()->hash(), self::TTL_SECONDS, fn (): array => array_map('intval', [
            ...$this->enquiryCounts(),
            ...$this->bookingCounts(),
            ...$this->bookingStageCounts(),
            ...$this->operationCounts(),
        ]));
    }

    /** @return array<string, int> enquiry lists, quotations, campaigns, test drives */
    private function enquiryCounts(): array
    {
        $active = fn (): Builder => Enquiry::query()->where('is_active', 1);

        return [
            ...$this->countTogether([
                'all' => $active()->mainListing(),
                'xceler8' => $active()->xceler8(),
                'pending_in_dms' => Enquiry::query()->pendingInDms(),   // DEC-171
                'reference' => $active()->reference(),
                'virtual' => $active()->virtual(),
                'whatsapp' => $active()->whatsapp(),
                'hyperlocal' => $active()->hyperlocal(),
                'unassigned_quick' => $active()->unassignedQuick(),
                'assigned_quick' => $active()->assignedQuick(),
                'unassigned_long' => $active()->unassignedLong(),
                'assigned_long' => $active()->assignedLong(),
                'lost' => Enquiry::query()->where('is_active', 3),
                'exch_interest' => $active()->where(fn ($q) => $this->purchaseType($q, ['Exchange Buy', 'EXCHANGE_BUY'])),
                'exch_scrappage' => $active()->where(fn ($q) => $this->purchaseType($q, ['Scrappage', 'SCRAPPAGE'])),
                'exch_not_interested' => $active()->where(fn ($q) => $this->purchaseType($q, self::NOT_EXCHANGE)),
                'fin_interest' => $active()->whereIn('fin_mode', ['IN_HOUSE', 'In-house']),
                'fin_not_interested' => $active()->where(fn ($q) => $q->whereNull('fin_mode')->orWhere('fin_mode', '')->orWhereNotIn('fin_mode', ['IN_HOUSE', 'In-house'])),
                'crm_feedback_new_enq' => $active()->whereNotExists(fn (QueryBuilder $sub) => $sub->selectRaw('1')->from('xlr8_cre_enquiry_fup')
                    ->whereColumn('xlr8_cre_enquiry_fup.enquiry_id', 'xlr8_crm_enquiries.id')),   // indexed (BT-111)
            ]),
            'duplicate' => $this->duplicateEnquiries(),
            'quotation_all' => Quotation::query()->count(),   // D-23 (DEC-216): the always-zero "approved" badge is gone
            'campaign' => Campaign::query()->count(),
            'crm_feedback_new_td' => TestDrive::query()->count(),
        ];
    }

    /** @return array<string, int> booking pipeline (live / pending) */
    private function bookingCounts(): array
    {
        $b = self::BOOKINGS;
        $live = fn (): Builder => Booking::query()->whereIn("{$b}.status", [1, 8]);

        return [
            ...$this->countTogether([
                'booking_xceler8' => $live(),
                'booking_pending_pay' => $live()->where('b_type', 'Active')->whereIn('col_type', [2, 3])
                    ->where(fn ($q) => $q->whereRaw("booking_amount > COALESCE((SELECT SUM(amount) FROM xlr8_booking_amount WHERE xlr8_booking_amount.bid = {$b}.id AND xlr8_booking_amount.deleted_at IS NULL), 0)")
                        ->orWhereNull('receipt_no')->orWhere('receipt_no', '')),
                'booking_pending_dms' => Booking::query()->missingDmsData(),   // DEC-171: KYC folded in, no hold filter
                'booking_pending_kyc' => $live()->where(fn ($q) => $q->whereNull('pan_no')->orWhere('pan_no', '')->orWhereNull('adhar_no')->orWhere('adhar_no', '')),
                'transaction_otf' => $live()->where(fn ($q) => $q->where('votf_status', '>=', 1)->orWhereNotNull('votf_no')),
                'ready_to_invoice' => $live()->where('votf_status', 2),
                'refund_requested' => Booking::query()->where('status', 4),
                'refund_refunded' => Booking::query()->where('status', 5),
                'refund_rejected' => Booking::query()->where('status', 7),
                'bkng_fin_retail' => Booking::query()->where("{$b}.status", 2)->where("{$b}.retail", 0),
                'crm_pending_invoices' => Booking::query()->where('dealer_status', 1),
                'crm_pending_rto' => Booking::query()->where('status', 2)
                    ->whereNotIn('id', fn (QueryBuilder $q) => $q->select('bid')->from('xlr8_booking_rto')->where('status', 2)),
                'crm_pending_deliveries' => Booking::query()->where('status', 2)
                    ->whereNotIn('id', fn (QueryBuilder $q) => $q->select('bid')->from('xlr8_booking_delivered')->where('status', 1)),
                'crm_feedback_new_booking' => Booking::query()->where('status', 1),
                'crm_feedback_cancelled_booking' => Booking::query()->where('status', 3),
                'crm_feedback_new_delivery' => Booking::query()->where('status', 2)
                    ->whereIn('id', fn (QueryBuilder $q) => $q->select('bid')->from('xlr8_booking_delivered')->where('status', 1)),
            ]),
            'booking_otf' => OtfBooking::query()->withTrashed()->where('is_active', 1)->count(),
        ];
    }

    /** @return array<string, int> booking stage → exchange / finance */
    private function bookingStageCounts(): array
    {
        $b = self::BOOKINGS;

        return [
            'bkng_exch_interest' => $this->withEnquiry(Booking::query())->where('enq.purchase_type', 'Exchange Buy')->count(),
            'bkng_exch_scrappage' => $this->withEnquiry(Booking::query())->where('enq.purchase_type', 'Scrappage')->count(),
            'bkng_exch_not_interested' => $this->withEnquiry(Booking::query())->whereIn('enq.purchase_type', ['First Time Buy', 'Additional Buy'])->count(),
            'bkng_fin_interest' => Booking::query()->leftJoin('xlr8_booking_finance as xf', "{$b}.id", '=', 'xf.bid')
                ->where("{$b}.status", '!=', 2)
                ->where(fn ($q) => $q->whereNull('xf.fin_mode')->orWhere('xf.fin_mode', 'In-house'))
                ->count(),
            'bkng_fin_not_interested' => $this->withEnquiry(Booking::query()->leftJoin('xlr8_booking_finance as f', "{$b}.id", '=', 'f.bid'), 'leftJoin')
                ->where(fn ($q) => $q->whereIn('f.fin_mode', ['Customer Self', 'Cash', 'Yet To Decide'])
                    ->orWhere(fn ($q2) => $q2->whereNull('f.fin_mode')->whereIn('enq.fin_mode', ['Customer Self', 'Cash', 'Yet To Decide'])))
                ->count(),
            'bkng_fin_payout' => Booking::query()->leftJoin('xlr8_booking_finance as f', "{$b}.id", '=', 'f.bid')
                ->where("{$b}.payout", 1)->where("{$b}.retail", 1)->where("{$b}.status", 2)
                ->where('f.fin_mode', 'In-house')->where('f.case_status', 2)
                ->count(),
        ];
    }

    /** @return array<string, int> transactions, pending operations, CRM feedback */
    private function operationCounts(): array
    {
        $b = self::BOOKINGS;

        return [
            'crm_pending_insurance' => Booking::query()->where("{$b}.status", 2)
                ->leftJoin('xlr8_booking_insurance as ins', "{$b}.id", '=', 'ins.bid')->whereNull('ins.bid')
                ->count(),
            'crm_pending_registration' => Booking::query()
                ->join('xlr8_booking_rto as rto', fn (JoinClause $j) => $j->on('rto.bid', '=', "{$b}.id")->where('rto.status', 1)->whereNull('rto.vh_rgn_no'))
                ->count(),
            'crm_pending_do' => Booking::query()->leftJoin('xlr8_booking_finance as f', "{$b}.id", '=', 'f.bid')
                ->whereNotIn('f.instrument_type', [1, 2])
                ->where(fn ($q) => $q->whereNull('f.instrument_ref_no')->orWhere('f.instrument_ref_no', ''))
                ->count(),
        ];
    }

    /**
     * Several counts of one table in one scan (DEC-207 P-25). Each builder keeps its own rules — the list's scopes, the
     * data scope and soft deletes, applied by `toBase()` — and its WHERE becomes one `SUM(CASE WHEN … THEN 1 ELSE 0 END)`
     * column. A builder with joins or grouping (which a WHERE alone cannot express) is counted on its own.
     *
     *   $this->countTogether(['live' => Booking::query()->where('status', 1), 'held' => Booking::query()->where('status', 6)]);
     *   // ['live' => 812, 'held' => 9] — one query
     *
     * @template TModel of Model
     *
     * @param  array<string, Builder<TModel>>  $counts  key => builder, all on one model
     * @return array<string, int>
     */
    private function countTogether(array $counts): array
    {
        $result = [];
        $columns = [];
        $bindings = [];
        $from = null;
        foreach ($counts as $key => $builder) {
            $base = $builder->toBase();
            if (! empty($base->joins) || ! empty($base->groups) || ! empty($base->havings) || ! empty($base->unions)) {
                $result[$key] = $builder->count();

                continue;
            }
            $from ??= $builder->getModel()->newQueryWithoutScopes()->toBase();
            $where = trim((string) $base->getGrammar()->compileWheres($base));
            $condition = $where === '' ? '1 = 1' : (string) preg_replace('/^where\s+/i', '', $where);
            $columns[] = "SUM(CASE WHEN {$condition} THEN 1 ELSE 0 END) AS `c{$this->alias($key)}`";
            array_push($bindings, ...$base->getRawBindings()['where']);
            $result[$key] = null;
        }
        if ($columns !== [] && $from !== null) {
            $row = (array) $from->selectRaw(implode(', ', $columns), $bindings)->first();
            foreach ($result as $key => $value) {
                $result[$key] ??= (int) ($row['c'.$this->alias($key)] ?? 0);
            }
        }

        return array_map('intval', $result);
    }

    /** A column alias for a count key (letters, digits and underscores only). */
    private function alias(string $key): string
    {
        return (string) preg_replace('/[^a-z0-9_]/i', '_', $key);
    }

    /**
     * Joins the booking's enquiry as `enq`, matched by id, `XENQ-{id}`, enquiry no. or quick enquiry no. (the same match
     * as the booking lists, BT-003).
     *
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    private function withEnquiry(Builder $query, string $join = 'join'): Builder
    {
        $b = self::BOOKINGS;

        // BT-052 (to-do 1.51): the indexed enquiry link, not the four-way OR on `enq_no`
        return $query->{$join}(self::ENQUIRIES.' as enq', fn (JoinClause $j) => $j->on('enq.id', '=', "{$b}.enquiry_id"));
    }

    /** CRM purchase type, else the enquiry's own purchase type when the CRM one is empty. */
    private function purchaseType(Builder $q, array $types): Builder
    {
        return $q->whereIn('purchase_type_crm', $types)
            ->orWhere(fn ($s) => $s->where(fn ($s2) => $s2->whereNull('purchase_type_crm')->orWhere('purchase_type_crm', ''))->whereIn('purchase_type', $types));
    }

    /** Active enquiries sharing a mobile + segment with another open enquiry. */
    private function duplicateEnquiries(): int
    {
        $table = self::ENQUIRIES;
        $excluded = ['Lost', 'Dropped', 'Delivered', 'LOST', 'DROPPED', 'DELIVERED'];
        $duplicates = Enquiry::query()->withoutGlobalScopes()->toBase()
            ->select('mobile', 'segment_code')
            ->where('is_active', 1)->whereNotNull('mobile')->where('mobile', '!=', '')->whereNotNull('segment_code')
            ->whereNotIn('stage', $excluded)
            ->groupBy('mobile', 'segment_code')
            ->havingRaw('COUNT(id) > 1');

        return Enquiry::query()
            ->joinSub($duplicates, 'duplicates', fn (JoinClause $j) => $j->on("{$table}.mobile", '=', 'duplicates.mobile')
                ->on("{$table}.segment_code", '=', 'duplicates.segment_code'))
            ->whereNotIn("{$table}.stage", $excluded)
            ->count();
    }
}
