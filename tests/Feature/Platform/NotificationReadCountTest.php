<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Models\Utilities\Noty\Notification;
use App\Models\Utilities\Noty\NotificationsMaster;
use App\Services\Platform\Notify\NotifyService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * BUG-290: marking a notification read / unread through the model keeps the user's unread badge count in step (it used
 * to call a `notificationsMaster` relation that does not exist, so the count never changed).
 */
class NotificationReadCountTest extends TestCase
{
    use DatabaseTransactions;

    public function test_marking_read_and_unread_updates_the_unread_count(): void
    {
        $user = User::create(['username' => 'noty_'.uniqid(), 'password' => bcrypt('x'), 'user_type' => 'Emp', 'is_active' => 1]);
        $notification = Notification::query()->create(['user_id' => $user->id, 'type' => 'TEST', 'kind' => 'N',
            'title' => 'Read me', 'description' => 'body', 'is_read' => false, 'priority' => 'normal']);
        $notify = app(NotifyService::class);
        $unread = fn () => (int) $notify->recount($user->id)->fresh()->unread_count;
        $before = $unread();

        $notify->mark($user->id, 'N', $notification->id, NotifyService::READ);
        $this->assertSame($before - 1, (int) NotificationsMaster::query()->where('user_id', $user->id)->value('unread_count'));

        $notify->mark($user->id, 'N', $notification->id, NotifyService::UNREAD);
        $this->assertSame($before, (int) NotificationsMaster::query()->where('user_id', $user->id)->value('unread_count'));
    }
}
