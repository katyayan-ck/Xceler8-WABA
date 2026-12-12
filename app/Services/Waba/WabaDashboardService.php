<?php

declare(strict_types=1);

namespace App\Services\Waba;

use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaConversation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * WhatsApp → Dashboard, the campaign view (WhatsApp MOM point 5, DEC-291 phase 6): for the campaigns started (or
 * scheduled) in a period — optionally of one account — the totals sent / delivered / read / replied / failed / pending,
 * the delivered / read / replied rates of the sent messages, and one row per campaign with its progress. Read only.
 *
 *   $board = app(WabaDashboardService::class)->campaigns(now()->subDays(30), now(), 'WA0001');
 *   $board['totals']['replied_rate'];   // 12 (% of sent)
 */
class WabaDashboardService
{
    /** Counters summed into the totals. */
    private const COUNTERS = ['total_count', 'sent_count', 'delivered_count', 'read_count', 'replied_count', 'failed_count', 'skipped_count'];

    /**
     * The campaign view of the dashboard; `$purposeCode` keeps one campaign purpose (DEC-368).
     *
     *   $board = app(WabaDashboardService::class)->campaigns(now()->subDays(30), now(), null, 'SERVICE_REMINDER');
     *
     * @return array{totals: array<string, int>, campaigns: list<array{code: string, name: string, purpose: ?string, account: string, status: string, tone: string, when: ?Carbon, total: int, sent: int, delivered: int, read: int, replied: int, failed: int, pending: int, progress: int, delivered_rate: int, read_rate: int, replied_rate: int}>}
     */
    public function campaigns(Carbon $from, Carbon $to, ?string $accountCode = null, ?string $purposeCode = null): array
    {
        $campaigns = WabaCampaign::query()->with('account:id,code,name')
            ->where('status', '!=', 'DRAFT')
            ->when($accountCode, fn ($q, $a) => $q->where('account_code', $a))
            ->when($purposeCode, fn ($q, $p) => $q->where('purpose_code', $p))
            ->where(fn ($q) => $q->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
                ->orWhere(fn ($q) => $q->whereNull('started_at')->whereBetween('scheduled_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])))
            ->orderByDesc('started_at')->orderByDesc('id')->limit(200)->get();
        $pending = WabaCampaignRecipient::query()->whereIn('campaign_code', $campaigns->pluck('code'))
            ->whereIn('status', ['PENDING', 'SENDING', 'UNCONFIRMED'])->selectRaw('campaign_code, count(*) as n')
            ->groupBy('campaign_code')->pluck('n', 'campaign_code');

        $totals = array_fill_keys(self::COUNTERS, 0) + ['pending_count' => 0];
        $rows = [];
        foreach ($campaigns as $c) {
            foreach (self::COUNTERS as $k) {
                $totals[$k] += (int) $c->{$k};
            }
            $totals['pending_count'] += (int) ($pending[$c->code] ?? 0);
            $rows[] = [
                'code' => $c->code, 'name' => $c->name, 'purpose' => $c->purposeLabel(), 'account' => (string) ($c->account->name ?? $c->account_code),
                'status' => $c->status, 'tone' => $c->statusTone(), 'when' => $c->started_at ?? $c->scheduled_at,
                'total' => (int) $c->total_count, 'sent' => (int) $c->sent_count, 'delivered' => (int) $c->delivered_count,
                'read' => (int) $c->read_count, 'replied' => (int) $c->replied_count, 'failed' => (int) $c->failed_count,
                'pending' => (int) ($pending[$c->code] ?? 0), 'progress' => $c->progress(),
                'delivered_rate' => $c->rate((int) $c->delivered_count), 'read_rate' => $c->rate((int) $c->read_count),
                'replied_rate' => $c->rate((int) $c->replied_count),
            ];
        }
        $rate = fn (string $k) => $totals['sent_count'] > 0 ? (int) round($totals[$k] * 100 / $totals['sent_count']) : 0;
        $totals += ['campaigns' => count($rows), 'delivered_rate' => $rate('delivered_count'), 'read_rate' => $rate('read_count'), 'replied_rate' => $rate('replied_count')];

        return ['totals' => $totals, 'campaigns' => $rows];
    }

    /** A chat counts as closing soon when its reply window ends within this many hours (DEC-371). */
    public const CLOSING_SOON_HOURS = 4;

    /**
     * DEC-371 (meeting 05-12, to-do 1.135): chats whose 24-hour reply window is open — so they expire within 24 hours —
     * of an already scoped conversation query (the reporting chain, DEC-317), optionally of one account: all of them,
     * those still waiting for our reply (the customer wrote last) and those closing within CLOSING_SOON_HOURS.
     *
     *   $tile = $dashboard->expiringChats($access->scopeConversations(WabaConversation::query(), $user), 'WA0001');
     *   // ['open' => 7, 'waiting' => 3, 'soon' => 2]
     *
     * @param  Builder<WabaConversation>  $conversations
     * @return array{open: int, waiting: int, soon: int}
     */
    public function expiringChats(Builder $conversations, ?string $accountCode = null): array
    {
        $open = $conversations->where('last_inbound_at', '>', now()->subHours(WabaConversation::WINDOW_HOURS))
            ->when($accountCode !== null && $accountCode !== '', fn (Builder $q) => $q->where('account_code', $accountCode));

        return [
            'open' => (clone $open)->count(),
            'waiting' => (clone $open)->where('last_direction', 'IN')->count(),
            'soon' => (clone $open)->where('last_inbound_at', '<=', now()->subHours(WabaConversation::WINDOW_HOURS - self::CLOSING_SOON_HOURS))->count(),
        ];
    }
}
