<?php

namespace Tests\Feature\Api;

use App\Models\IAM\DeviceSession;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The v1 notification / alert / message / device endpoints answer exactly as recorded (the mobile app's contract,
 * DEC-004): every endpoint, its filters and its 403 / 404 answers, compared with `tests/RouteSnapshots/notification-api-v1.json`
 * after the volatile values (record ids, timestamps, request ids, generated names) are replaced by placeholders.
 * Report A6 (moving the controller's queries into the service) must leave this snapshot unchanged.
 *
 * Record ids are mapped per record type (two tables can hand out the same number): the type comes from the key (`user_id`,
 * `sender.id`, `reference_id` …) or, for a plain `id`, from the endpoint's group.
 *
 *   UPDATE_SNAPSHOT=1 php artisan test --filter=NotificationApiContractTest   // re-record (only for an intended change)
 */
class NotificationApiContractTest extends TestCase
{
    use DatabaseTransactions;

    private const SNAPSHOT = 'tests/RouteSnapshots/notification-api-v1.json';

    /** @var array<string, array<int, string>> record type => id => placeholder */
    private array $ids = [];

    /** @var array<string, string> placeholder => id (for building the URLs) */
    private array $byLabel = [];

    /** @var array<string, string> generated text (usernames, device ids) => placeholder */
    private array $texts = [];

    private function remember(string $type, int $id, string $label): void
    {
        $this->ids[$type][$id] = $label;
        $this->byLabel[$label] = (string) $id;
    }

    private function user(string $as): User
    {
        $user = User::create(['username' => 'nca_'.$as.'_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $this->remember('user', (int) $user->id, '<user'.$as.'>');
        $this->texts[(string) $user->username] = '<username'.$as.'>';

        return $user;
    }

    /** @return array{Authorization: string, device: string} */
    private function token(User $user, string $as): array
    {
        $device = 'zq-'.uniqid();
        DeviceSession::query()->create(['user_id' => $user->id, 'device_id' => $device, 'device_name' => 'test', 'platform' => 'android', 'last_active_at' => now()]);
        $this->texts[$device] = '<device'.$as.'>';

        return ['Authorization' => 'Bearer '.$user->createToken('test', ['device_id:'.$device])->plainTextToken, 'device' => $device];
    }

    /** @param  array<string, string>  $headers */
    private function hit(string $method, string $uri, array $headers, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();   // one fresh request per call (the test app keeps resolved guards)
        unset($headers['device']);

        return $this->json($method, $uri, $body, $headers);
    }

    /** The record type an integer under $key holds; $group is the endpoint's own type (for a plain `id`). */
    private function typeOf(string $key, string $parent, string $group): ?string
    {
        return match (true) {
            in_array($key, ['user_id', 'sender_id', 'receiver_id', 'owner_id', 'other_user_id'], true), str_ends_with($key, '_by') => 'user',
            $key === 'reference_id' => 'ref',
            $key === 'notification_id' => 'notification',
            $key === 'alert_id' => 'alert',
            $key === 'message_id' => 'message',
            $key === 'id' => in_array($parent, ['sender', 'receiver', 'user'], true) ? 'user' : $group,
            default => null,
        };
    }

    /** Placeholders for record ids, timestamps, request ids and generated text, recursively. */
    private function normalise(mixed $value, string $group, string $key = '', string $parent = ''): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->normalise($v, $group, (string) $k, is_int($k) ? $parent : $key);
            }

            return $out;
        }
        if (in_array($key, ['request_id', 'timestamp', 'time_taken', 'sync_timestamp'], true) || (str_ends_with($key, '_at') && $value !== null)) {
            return '<'.$key.'>';
        }
        if (is_int($value) && ($type = $this->typeOf($key, $parent, $group)) !== null && isset($this->ids[$type][$value])) {
            return $this->ids[$type][$value];
        }
        if (is_string($value)) {
            if (isset($this->texts[$value])) {
                return $this->texts[$value];
            }
            // a name ("Pixel 8") is never an id — ids are replaced in messages only (row 8 on a fresh copy, DEC-220)
            $ids = str_ends_with($key, '_name') ? [] : ($this->ids[$group] ?? []) + ($this->ids['user'] ?? []);
            foreach ($this->texts + $ids as $real => $placeholder) {
                $value = (string) preg_replace('/(?<![\w-])'.preg_quote((string) $real, '/').'(?![\w-])/', $placeholder, $value);
            }
        }

        return $value;
    }

    public function test_every_endpoint_answers_as_recorded(): void
    {
        Queue::fake();
        Http::fake();
        $a = $this->user('A');
        $b = $this->user('B');
        $ha = $this->token($a, 'A');
        $hb = $this->token($b, 'B');
        $svc = app(NotificationService::class);

        foreach ([['nA1', $a, 'booking', 'Booking ready'], ['nA2', $a, 'enquiry', 'New enquiry'], ['nB1', $b, 'booking', 'Not yours']] as [$name, $to, $type, $title]) {
            $this->remember('notification', (int) $svc->sendAndLogNotification($to, $type, $title, 'Body of '.$title, 'booking', 7001)->id, '<'.$name.'>');
            $this->travel(1)->seconds();   // distinct created_at: "newest first" must not tie
        }
        $this->remember('alert', (int) $svc->sendAlert($a, 'high', 'Alert for A', 'Check it', 'booking', 7002)->id, '<alertA>');
        $this->travel(1)->seconds();
        $this->remember('alert', (int) $svc->sendAlert($b, 'low', 'Alert for B', 'Not yours', 'booking', 7003)->id, '<alertB>');
        $this->travel(1)->seconds();
        $this->remember('message', (int) $svc->sendMessage($b, $a, 'Hello A')->id, '<msgBA>');
        $this->travel(1)->seconds();
        $this->remember('message', (int) $svc->sendMessage($a, $b, 'Hello B')->id, '<msgAB>');
        $this->travel(1)->seconds();
        foreach ([7001, 7002, 7003] as $i => $ref) {
            $this->remember('ref', $ref, '<ref'.($i + 1).'>');
        }
        $ids = $this->byLabel;

        $steps = [];
        $record = function (string $label, TestResponse $r) use (&$steps): TestResponse {
            $steps[$label] = ['status' => $r->status(), 'body' => $r->json()];

            return $r;
        };

        $device = $record('devices.register', $this->hit('POST', '/api/v1/devices/register', $ha,
            ['device_id' => $ha['device'], 'device_name' => 'Pixel 8', 'platform' => 'Android', 'fcm_token' => 'fcm-one']))->json('data.id');
        $this->remember('device', (int) $device, '<deviceRow>');
        $record('devices.index', $this->hit('GET', '/api/v1/devices', $ha));
        $record('notifications.index', $this->hit('GET', '/api/v1/notifications', $ha));
        $record('notifications.index.type', $this->hit('GET', '/api/v1/notifications?type=enquiry', $ha));
        $record('notifications.index.unread_sorted', $this->hit('GET', '/api/v1/notifications?read_status=unread&sort_by=priority&sort_order=asc&per_page=1&page=2', $ha));
        $record('notifications.unread', $this->hit('GET', '/api/v1/notifications/unread', $ha));
        $record('alerts.index', $this->hit('GET', '/api/v1/alerts', $ha));
        $record('alerts.index.severity', $this->hit('GET', '/api/v1/alerts?severity=low', $ha));
        $record('messages.index', $this->hit('GET', '/api/v1/messages/user/'.$b->id, $ha));
        $sent = $record('messages.send', $this->hit('POST', '/api/v1/messages/user/'.$b->id, $ha, ['message_text' => 'Reply', 'message_type' => 'text']))->json('data.id');
        $this->remember('message', (int) $sent, '<msgSent>');
        $record('messages.send.unknown_user', $this->hit('POST', '/api/v1/messages/user/999999999', $ha, ['message_text' => 'x', 'message_type' => 'text']));
        $record('messages.send.invalid', $this->hit('POST', '/api/v1/messages/user/'.$b->id, $ha, ['message_type' => 'video']));
        $record('notifications.read', $this->hit('POST', '/api/v1/notifications/'.$ids['<nA1>'].'/read', $ha));
        $record('notifications.read.not_owner', $this->hit('POST', '/api/v1/notifications/'.$ids['<nB1>'].'/read', $ha));
        $record('notifications.read.missing', $this->hit('POST', '/api/v1/notifications/999999999/read', $ha));
        $record('notifications.read_all', $this->hit('POST', '/api/v1/notifications/mark-all-read', $ha));
        $record('notifications.delete.not_owner', $this->hit('DELETE', '/api/v1/notifications/'.$ids['<nB1>'], $ha));
        $record('notifications.delete', $this->hit('DELETE', '/api/v1/notifications/'.$ids['<nA2>'], $ha));
        $record('alerts.read', $this->hit('POST', '/api/v1/alerts/'.$ids['<alertA>'].'/read', $ha));
        $record('alerts.read.not_owner', $this->hit('POST', '/api/v1/alerts/'.$ids['<alertB>'].'/read', $ha));
        $record('messages.read', $this->hit('POST', '/api/v1/messages/'.$ids['<msgBA>'].'/read', $ha));
        $record('messages.read.not_receiver', $this->hit('POST', '/api/v1/messages/'.$ids['<msgAB>'].'/read', $ha));
        $record('messages.read.missing', $this->hit('POST', '/api/v1/messages/999999999/read', $ha));
        $record('devices.delete.missing', $this->hit('DELETE', '/api/v1/devices/no-such-device', $ha));
        $record('devices.delete', $this->hit('DELETE', '/api/v1/devices/'.$ha['device'], $ha));
        $record('devices.revoke_all', $this->hit('POST', '/api/v1/devices/revoke-all', $hb));

        $groups = ['devices' => 'device', 'notifications' => 'notification', 'alerts' => 'alert', 'messages' => 'message'];
        $actual = [];
        foreach ($steps as $label => $step) {
            $actual[$label] = $this->normalise($step, $groups[strtok($label, '.')]);
        }
        $path = base_path(self::SNAPSHOT);
        if (getenv('UPDATE_SNAPSHOT') === '1' || ! is_file($path)) {
            file_put_contents($path, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
            $this->markTestSkipped('snapshot recorded: '.self::SNAPSHOT);
        }

        $this->assertSame(json_decode((string) file_get_contents($path), true), json_decode((string) json_encode($actual), true));
    }
}
