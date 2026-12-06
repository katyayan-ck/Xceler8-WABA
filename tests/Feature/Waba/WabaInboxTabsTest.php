<?php

declare(strict_types=1);

namespace Tests\Feature\Waba;

use App\Models\Waba\WabaConversation;
use App\Services\Waba\WabaInboxService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-333: the inbox tabs split conversations by the 24-hour reply window (open = the customer wrote in the last 24 h,
 * template only = not), plus Unread; each tab shows its count and the list shows only that tab's conversations.
 */
class WabaInboxTabsTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    public function test_tabs_count_and_filter_by_the_reply_window(): void
    {
        $this->actAs($this->superadmin());
        $account = $this->account();
        $this->conversationRow($account, ['phone' => '919000700001', 'name' => 'ZQ Open Window', 'last_inbound_at' => now()->subHour(), 'last_message_at' => now()->subHour(), 'unread_count' => 2]);
        $this->conversationRow($account, ['phone' => '919000700002', 'name' => 'ZQ Closed Window', 'last_inbound_at' => now()->subHours(30), 'last_message_at' => now()->subHours(30)]);
        $this->conversationRow($account, ['phone' => '919000700003', 'name' => 'ZQ Never Wrote', 'last_message_at' => now()->subHours(2)]);

        $counts = app(WabaInboxService::class)->tabCounts(WabaConversation::query()->where('account_code', $account->code));
        $this->assertSame(['all' => 3, 'open' => 1, 'closed' => 2, 'unread' => 1, 'replies' => 3], $counts);

        $this->get(route('waba.inbox.index', ['account' => $account->code, 'tab' => 'open']))->assertOk()
            ->assertSee('ZQ Open Window')->assertDontSee('ZQ Closed Window')->assertSee('Reply window');
        $this->get(route('waba.inbox.index', ['account' => $account->code, 'tab' => 'closed']))->assertOk()
            ->assertSee('ZQ Closed Window')->assertSee('ZQ Never Wrote')->assertDontSee('ZQ Open Window');
        $this->get(route('waba.inbox.index', ['account' => $account->code, 'unread' => 1]))->assertOk()   // the old switch's links
            ->assertSee('ZQ Open Window')->assertDontSee('ZQ Never Wrote');
    }
}
