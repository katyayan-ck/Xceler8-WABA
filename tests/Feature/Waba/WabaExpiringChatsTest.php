<?php

declare(strict_types=1);

namespace Tests\Feature\Waba;

use App\Models\Waba\WabaConversation;
use App\Services\Waba\WabaDashboardService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-371 (WhatsApp meeting 05-12, to-do 1.135): the dashboard tile of chats expiring within 24 hours (reply window
 * open) opens the inbox's Reply window tab sorted by the closing time, soonest first.
 */
class WabaExpiringChatsTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    public function test_the_tile_counts_open_windows_and_the_inbox_lists_the_soonest_closing_first(): void
    {
        $this->actAs($this->superadmin());
        $account = $this->account();
        $row = fn (string $phone, string $name, int $hoursAgo, string $last) => $this->conversationRow($account, ['phone' => $phone,
            'name' => $name, 'last_inbound_at' => now()->subHours($hoursAgo), 'last_message_at' => now()->subMinutes(5), 'last_direction' => $last]);
        $row('919000710001', 'ZQ Fresh Chat', 1, 'OUT');
        $row('919000710002', 'ZQ Closing Chat', 22, 'IN');
        $row('919000710003', 'ZQ Expired Chat', 30, 'IN');

        $tile = app(WabaDashboardService::class)->expiringChats(WabaConversation::query(), $account->code);
        $this->assertSame(['open' => 2, 'waiting' => 1, 'soon' => 1], $tile);

        $this->get(route('waba.dashboard.index', ['account' => $account->code]))->assertOk()
            ->assertSee('Chats expiring within 24 hours')->assertSee('tab=open&amp;sort=expiry', false);
        $this->get(route('waba.inbox.index', ['tab' => 'open', 'sort' => 'expiry', 'account' => $account->code]))->assertOk()
            ->assertSeeInOrder(['ZQ Closing Chat', 'ZQ Fresh Chat'])->assertDontSee('ZQ Expired Chat')->assertSee('closes in 2 h');
        $this->get(route('waba.inbox.index', ['tab' => 'open', 'account' => $account->code]))->assertOk()
            ->assertSee('ZQ Fresh Chat');
    }
}
