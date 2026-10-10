<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Models\Utilities\Noty\Notification;
use App\Services\Platform\Comms\MyCommunicationsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * My communications (owner 04-10, DEC-102): every user opens their own Inbox / Outbox with one tab per channel and never
 * sees another user's items.
 */
class MyCommunicationsTest extends TestCase
{
    use DatabaseTransactions;

    private function user(): User
    {
        return User::create(['username' => 'comms_'.uniqid(), 'password' => bcrypt('x'), 'user_type' => 'Emp', 'is_active' => 1]);
    }

    private function notification(User $to, ?User $from, string $title): Notification
    {
        return Notification::query()->create(['user_id' => $to->id, 'sender_id' => $from?->id, 'type' => 'TEST', 'kind' => 'N',
            'title' => $title, 'description' => 'body', 'is_read' => false, 'priority' => 'normal']);
    }

    public function test_every_tab_of_both_boxes_opens_for_a_plain_user(): void
    {
        $user = $this->user();
        $this->app['auth']->guard('backpack')->setUser($user);

        foreach (MyCommunicationsService::CHANNELS as $box => $channels) {
            foreach (array_keys($channels) as $channel) {
                $this->get(route('utils.mycomms.index', ['box' => $box, 'channel' => $channel]))->assertOk()->assertSee('My communications');
            }
        }
    }

    public function test_a_user_sees_only_their_own_items(): void
    {
        [$me, $other] = [$this->user(), $this->user()];
        $this->notification($me, $other, 'For me '.uniqid());
        $this->notification($other, $me, 'Not mine '.uniqid());
        $this->app['auth']->guard('backpack')->setUser($me);

        $page = $this->get(route('utils.mycomms.index', ['box' => 'inbox', 'channel' => 'notifications']))->assertOk();
        $page->assertSee('For me')->assertDontSee('Not mine');
        $counts = app(MyCommunicationsService::class)->counts($me->id);
        $this->assertSame(1, $counts['inbox']['notifications']);
        $this->assertSame($counts['inbox_total'] + $counts['outbox_total'], $counts['total']);
    }

    public function test_mail_sms_and_calls_are_not_offered_and_the_avatar_shows_the_count(): void
    {
        $me = $this->user();
        $this->notification($me, null, 'Count me '.uniqid());
        $this->app['auth']->guard('backpack')->setUser($me);

        foreach (MyCommunicationsService::CHANNELS as $channels) {
            $this->assertEmpty(array_intersect(['mail', 'sms', 'calls'], array_keys($channels)));
        }
        $this->get(route('utils.mycomms.index'))->assertOk()->assertSee('xl-avatar-count', false)->assertDontSee('xl-bell', false);
    }

    public function test_an_unknown_channel_falls_back_to_the_first_tab(): void
    {
        $this->app['auth']->guard('backpack')->setUser($this->user());

        $this->get(route('utils.mycomms.index', ['box' => 'outbox', 'channel' => 'pigeon']))->assertOk()->assertSee('WhatsApp');
    }
}
