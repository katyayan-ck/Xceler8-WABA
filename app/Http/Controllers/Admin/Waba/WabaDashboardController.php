<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Waba;

use App\Http\Controllers\Controller;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaConversation;
use App\Services\Sales\Enquiry\EnquiryTeamAccessService;
use App\Services\Waba\WabaDashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * WhatsApp → Dashboard (DEC-291 phase 6, WhatsApp MOM point 5): the campaign view — totals and rates of the campaigns
 * of a period, one row per campaign. Gate: `waba.wdsh.vw`.
 */
class WabaDashboardController extends Controller
{
    /** Inject the dashboard service and the chat access rule (DEC-317). */
    public function __construct(private readonly WabaDashboardService $dashboard, private readonly EnquiryTeamAccessService $access) {}

    /** The campaign view for `from` / `to` (ISO dates; default the last 30 days), an optional `account` code and `purpose` (DEC-368). */
    public function index(Request $request): View
    {
        if (! backpack_user()->can('waba.wdsh.vw')) {
            abort(403, 'You do not have permission to open the WhatsApp dashboard.');
        }
        $to = $this->date($request->query('to')) ?? Carbon::today();
        $from = $this->date($request->query('from')) ?? $to->copy()->subDays(30);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $account = $request->filled('account') ? (string) $request->query('account') : null;
        $purpose = $request->filled('purpose') ? (string) $request->query('purpose') : null;   // DEC-368

        return view('admin.waba.dashboard.index', [
            'title' => __('waba.titles.dashboard'),
            'board' => $this->dashboard->campaigns($from, $to, $account, $purpose),
            // DEC-371: chats whose reply window closes within 24 h — for inbox users, their own chats only
            'expiring' => backpack_user()->can('waba.winb.mg')
                ? $this->dashboard->expiringChats($this->access->scopeConversations(WabaConversation::query(), backpack_user()), $account)
                : null,
            'from' => $from, 'to' => $to, 'account' => $account, 'purpose' => $purpose, 'purposes' => WabaCampaign::purposes(),
            'accounts' => WabaAccount::query()->orderBy('name')->get()->mapWithKeys(fn (WabaAccount $a) => [$a->code => $a->label()])->all(),
        ]);
    }

    /** An ISO date from the query, or null. */
    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $value)?->startOfDay();
    }
}
