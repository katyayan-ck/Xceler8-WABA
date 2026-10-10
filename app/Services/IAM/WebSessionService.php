<?php

declare(strict_types=1);

namespace App\Services\IAM;

use App\Models\IAM\DeviceSession;
use App\Models\IAM\WebSession;
use App\Models\User;
use App\Support\Result;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

/**
 * Where a user is signed in (to-do S9, DEC-107): their browsers (`xlr8_iam_web_session`, the only writer) and their
 * mobile-app devices (`xlr8_iam_device_session` + Sanctum tokens bound with a `device_id:<id>` ability).
 *   $sessions->touch($request, $user);             // admin middleware: record / refresh this browser (≤ 1 write a minute)
 *   $sessions->isSignedOut($request);              // true → this browser was signed out from elsewhere
 *   $sessions->forUser($user, $request);           // ['web' => [...], 'devices' => [...]] for the Sessions card
 *   $sessions->signOutBrowser($user, $id, $request) / signOutDevice($user, $id) / signOutEverywhereElse($user, $request)
 *   $sessions->markOtherBrowsersSignedOut($user, $request);   // after a password change (browsers only)
 * Only ever acts on the given user's own rows.
 */
class WebSessionService
{
    /** Seconds between two "last active" writes for the same browser. */
    private const TOUCH_EVERY = 60;

    /** Rows not used for this many days are purged (`PurgeWebSessions`). */
    public const RETENTION_DAYS = 30;

    /** SHA-256 of the request's session id (the raw id is never stored). */
    public function hash(Request $request): ?string
    {
        if (! $request->hasSession()) {
            return null;
        }
        $id = $request->session()->getId();

        return $id !== '' ? hash('sha256', $id) : null;
    }

    /**
     * Records this browser for the user, or refreshes its last use, IP and label. Never throws: a failed write must not
     * block the request.
     */
    public function touch(Request $request, User $user): void
    {
        $hash = $this->hash($request);
        if ($hash === null) {
            return;
        }

        try {
            $row = WebSession::query()->withTrashed()->where('session_hash', $hash)->first();
            if ($row !== null && (int) $row->user_id !== (int) $user->getKey()) {
                return;   // a session id never changes owner; ignore rather than overwrite another user's row
            }
            $agent = mb_substr((string) $request->userAgent(), 0, 255);
            if ($row === null) {
                WebSession::query()->create([
                    'user_id' => $user->getKey(),
                    'session_hash' => $hash,
                    'ip_address' => $request->ip(),
                    'user_agent' => $agent,
                    'device_label' => $this->label($agent),
                    'last_active_at' => now(),
                ]);

                return;
            }
            $stale = $row->last_active_at === null || $row->last_active_at->lt(now()->subSeconds(self::TOUCH_EVERY));
            if ($stale || $row->ip_address !== $request->ip()) {
                $row->forceFill(['ip_address' => $request->ip(), 'last_active_at' => now()])->save();
            }
        } catch (Throwable $e) {
            Log::warning('[Sessions] could not record the web session: '.$e->getMessage());
        }
    }

    /** True when this browser's session was signed out from the Sessions card (here or in another browser). */
    public function isSignedOut(Request $request): bool
    {
        $hash = $this->hash($request);

        return $hash !== null && WebSession::query()->where('session_hash', $hash)->whereNotNull('signed_out_at')->exists();
    }

    /** Marks this browser's row signed out (the user signed out normally). */
    public function markSignedOut(Request $request): void
    {
        $hash = $this->hash($request);
        if ($hash === null) {
            return;
        }
        try {
            WebSession::query()->where('session_hash', $hash)->whereNull('signed_out_at')->update(['signed_out_at' => now()]);
        } catch (Throwable $e) {
            Log::warning('[Sessions] could not mark the web session signed out: '.$e->getMessage());
        }
    }

    /**
     * The user's signed-in browsers (used within the session lifetime) and app devices, newest first.
     *
     * @return array{
     *     web: list<array{id: int, label: string, ip: string|null, last_active: Carbon|null, current: bool}>,
     *     devices: list<array{id: int, name: string, platform: string|null, last_active: Carbon|null}>
     * }
     */
    public function forUser(User $user, ?Request $request = null): array
    {
        $current = $request !== null ? $this->hash($request) : null;
        $since = now()->subMinutes(max(1, (int) config('session.lifetime', 120)));

        $web = WebSession::query()
            ->where('user_id', $user->getKey())
            ->signedIn()
            ->where(fn ($q) => $q->where('last_active_at', '>=', $since)->orWhere('session_hash', $current ?? ''))
            ->orderByDesc('last_active_at')
            ->get()
            ->map(fn (WebSession $s) => [
                'id' => (int) $s->id,
                'label' => (string) ($s->device_label ?: 'Unknown browser'),
                'ip' => $s->ip_address,
                'last_active' => $s->last_active_at,
                'current' => $current !== null && hash_equals($s->session_hash, $current),
            ])
            ->sortByDesc('current')
            ->values()
            ->all();

        $devices = DeviceSession::query()
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_active_at')
            ->get()
            ->map(fn (DeviceSession $d) => [
                'id' => (int) $d->getKey(),
                'name' => (string) ($d->getAttribute('device_name') ?: 'Mobile device'),
                'platform' => $d->getAttribute('platform'),
                'last_active' => $d->getAttribute('last_active_at') ? Carbon::parse($d->getAttribute('last_active_at')) : null,
            ])
            ->values()
            ->all();

        return ['web' => $web, 'devices' => $devices];
    }

    /** Signs out one of the user's other browsers (not the current one — that is the normal Sign out). */
    public function signOutBrowser(User $user, int $id, Request $request): Result
    {
        $row = WebSession::query()->where('user_id', $user->getKey())->signedIn()->find($id);
        if ($row === null) {
            return Result::fail('IAM_SESSION_NOT_FOUND', __('iam.flash.session_not_found'));
        }
        if (hash_equals($row->session_hash, (string) $this->hash($request))) {
            return Result::fail('IAM_SESSION_CURRENT', __('iam.flash.session_current'));
        }
        $row->forceFill(['signed_out_at' => now()])->save();

        return Result::ok([], __('iam.flash.session_signed_out'), 'IAM_SESSION_SIGNED_OUT');
    }

    /** Signs out one of the user's app devices: its device row goes and every Sanctum token bound to it is deleted. */
    public function signOutDevice(User $user, int $id): Result
    {
        $device = DeviceSession::query()->where('user_id', $user->getKey())->find($id);
        if ($device === null) {
            return Result::fail('IAM_DEVICE_NOT_FOUND', __('iam.flash.device_not_found'));
        }
        DB::transaction(function () use ($user, $device) {
            $this->deviceTokens($user, (string) $device->getAttribute('device_id'))->each->delete();
            $device->delete();
        });

        return Result::ok([], __('iam.flash.device_signed_out'), 'IAM_DEVICE_SIGNED_OUT');
    }

    /** Signs out every other browser and every app device of the user; this browser stays signed in. */
    public function signOutEverywhereElse(User $user, Request $request): Result
    {
        $current = (string) $this->hash($request);
        $count = DB::transaction(function () use ($user, $current) {
            $web = WebSession::query()
                ->where('user_id', $user->getKey())
                ->signedIn()
                ->where('session_hash', '!=', $current)
                ->update(['signed_out_at' => now()]);
            $devices = DeviceSession::query()->where('user_id', $user->getKey())->get();
            foreach ($devices as $device) {
                $this->deviceTokens($user, (string) $device->getAttribute('device_id'))->each->delete();
                $device->delete();
            }

            return $web + $devices->count();
        });

        return Result::ok(['count' => $count], $count > 0 ? __('iam.flash.sessions_signed_out', ['count' => $count]) : __('iam.flash.sessions_none_other'), 'IAM_SESSIONS_SIGNED_OUT');
    }

    /**
     * Marks every other browser of the user signed out (a password change, which also ends them through
     * `logoutOtherDevices`); app devices are left alone. Returns how many rows changed.
     */
    public function markOtherBrowsersSignedOut(User $user, Request $request): int
    {
        return WebSession::query()
            ->where('user_id', $user->getKey())
            ->signedIn()
            ->where('session_hash', '!=', (string) $this->hash($request))
            ->update(['signed_out_at' => now()]);
    }

    /** Deletes rows not used for `RETENTION_DAYS` days; returns how many went. */
    public function purge(): int
    {
        return WebSession::query()->withTrashed()
            ->where(fn ($q) => $q->where('last_active_at', '<', now()->subDays(self::RETENTION_DAYS))->orWhereNull('last_active_at'))
            ->forceDelete();
    }

    /**
     * The user's Sanctum tokens bound to one app device (`device_id:<id>` ability, AuthService).
     *
     * @return Collection<int, PersonalAccessToken>
     */
    private function deviceTokens(User $user, string $deviceId): Collection
    {
        return $user->tokens()->get()->filter(fn (PersonalAccessToken $t) => in_array("device_id:{$deviceId}", (array) $t->getAttribute('abilities'), true));
    }

    /** "Chrome on Windows" from a user agent (a short label only — no fingerprinting). */
    private function label(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'unknown system',
        };

        return "{$browser} on {$os}";
    }
}
