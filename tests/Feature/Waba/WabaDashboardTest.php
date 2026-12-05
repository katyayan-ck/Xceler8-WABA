<?php

declare(strict_types=1);

namespace Tests\Feature\Waba;

use App\Models\User;
use App\Services\Waba\WabaDashboardService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-291 phase 6 (WhatsApp MOM point 5): the dashboard's campaign view — totals, rates and one row per campaign of the
 * period; the page needs `waba.wdsh.vw`.
 */
class WabaDashboardTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    public function test_the_campaign_view_sums_the_period_and_shows_each_campaign(): void
    {
        $this->actAs($this->superadmin());
        $this->fakeMeta();
        $account = $this->account();
        $campaign = $this->sentCampaign($account, $this->template($account), "9876500051, A\n9876500052, B", 'ZQ Dashboard Run');

        $board = app(WabaDashboardService::class)->campaigns(now()->subDay(), now(), $account->code);
        $this->assertSame([1, 2, 2], [$board['totals']['campaigns'], $board['totals']['total_count'], $board['totals']['sent_count']]);
        $this->assertSame([$campaign->code, 100], [$board['campaigns'][0]['code'], $board['campaigns'][0]['progress']]);
        $this->assertSame(0, app(WabaDashboardService::class)->campaigns(now()->subDays(60), now()->subDays(40), $account->code)['totals']['campaigns'], 'outside the period');

        $this->get(route('waba.dashboard.index', ['account' => $account->code]))->assertOk()->assertSee('ZQ Dashboard Run')->assertSee('Replied');
    }

    public function test_the_dashboard_needs_its_permission(): void
    {
        $user = User::query()->whereDoesntHave('roles', fn ($q) => $q->where('name', 'superadmin'))->where('is_active', 1)->get()
            ->first(fn (User $u) => ! $u->can('waba.wdsh.vw'));
        if (! $user) {
            $this->markTestSkipped('No active user without waba.wdsh.vw in xlrm_testing.');
        }
        $this->actAs($user);
        $this->get(route('waba.dashboard.index'))->assertForbidden();
    }
}
