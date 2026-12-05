<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Waba;

use App\Http\Controllers\Controller;
use App\Models\Waba\WabaAccount;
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
    /** Inject the dashboard service. */
    public function __construct(private readonly WabaDashboardService $dashboard) {}

    /** The campaign view for `from` / `to` (ISO dates; default the last 30 days) and an optional `account` code. */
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

        return view('admin.waba.dashboard.index', [
            'title' => __('waba.titles.dashboard'),
            'board' => $this->dashboard->campaigns($from, $to, $account),
            'from' => $from, 'to' => $to, 'account' => $account,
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
