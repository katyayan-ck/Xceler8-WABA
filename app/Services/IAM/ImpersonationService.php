<?php

declare(strict_types=1);

namespace App\Services\IAM;

use App\Models\User;
use App\Services\OrgService;
use App\Services\Platform\Notify\Audience;
use App\Services\Platform\Settings\SettingsService;
use App\Support\Facades\Notify;
use App\Support\Result;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * "Login As" (DEC-117): a superadmin works as another user — their permissions, denials, menus and data scope — for
 * troubleshooting and testing. The login session stays the superadmin's; `ApplyImpersonation` swaps the user on each
 * admin request. Writes made while switched are stamped with the real superadmin (`realUserId()`), start / end are
 * audit rows, and the target is notified.
 *   app(ImpersonationService::class)->start($admin, $user, 'checking branch scope');   // Result
 *   app(ImpersonationService::class)->current();   // ['target' => User, 'by' => User, 'reason', 'started_at', 'expires_at'] | null
 *   app(ImpersonationService::class)->stop();      // Result
 */
class ImpersonationService
{
    /** Session key holding {target_id, by_id, reason, started_at, return_url}. */
    public const SESSION_KEY = 'xl.impersonation';

    /** Audit events written at start / end. */
    public const EVENT_STARTED = 'impersonation_started';

    public const EVENT_ENDED = 'impersonation_ended';

    /** Inject the settings reader (switch, time limit) and the lock check. */
    public function __construct(private readonly SettingsService $settings, private readonly AccountLockService $locks) {}

    /** Whether "Login as" is switched on (Settings → Security). */
    public function enabled(): bool
    {
        return (bool) $this->settings->get('security.impersonation_enabled', true);
    }

    /** Minutes a "Login as" session lasts. */
    public function minutes(): int
    {
        return max(5, (int) $this->settings->get('security.impersonation_minutes', 30));
    }

    /** Whether the current session is switched to another user. */
    public function isActive(): bool
    {
        return is_array(session()->get(self::SESSION_KEY));
    }

    /** The real (superadmin) user id while switched, else null — used for actor stamping and audits. */
    public function realUserId(): ?int
    {
        try {
            $data = app()->bound('session.store') ? session()->get(self::SESSION_KEY) : null;
        } catch (\Throwable) {
            return null;   // no session (queue worker, console)
        }

        return is_array($data) ? (int) $data['by_id'] : null;
    }

    /**
     * The person actually at the keyboard: the superadmin while switched, else the signed-in admin user. Use it
     * wherever the real person must prove who they are (screen unlock, BUG-243) or be named.
     */
    public function person(): ?User
    {
        $real = $this->realUserId();
        $user = $real !== null ? User::query()->find($real) : backpack_user();

        return $user instanceof User ? $user : null;
    }

    /** The impersonated user's id while switched, else null (audit tags). */
    public function targetUserId(): ?int
    {
        try {
            $data = app()->bound('session.store') ? session()->get(self::SESSION_KEY) : null;
        } catch (\Throwable) {
            return null;
        }

        return is_array($data) ? (int) $data['target_id'] : null;
    }

    /**
     * Why $actor may not log in as $target, or null when allowed.
     */
    public function refusal(User $actor, User $target): ?string
    {
        return match (true) {
            ! $this->enabled() => 'disabled',
            $this->isActive() => 'nested',
            ! $actor->isSuperAdmin() => 'not_superadmin',
            (int) $actor->getKey() === (int) $target->getKey() => 'self',
            $target->isSuperAdmin() => 'target_superadmin',
            ! $target->getAttribute('is_active') || $this->locks->isLocked($target) => 'target_inactive',
            default => null,
        };
    }

    /**
     * Users $actor may log in as, matching $term (username or name), for the user-menu picker (Select2 rows).
     * Same rules as refusal(): active, unlocked, not a superadmin, not the actor. Never shows person codes (BUG-206).
     *
     * @return list<array{id: int, text: string}>
     */
    public function candidates(User $actor, string $term, int $limit = 20): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2 || ! $actor->isSuperAdmin()) {
            return [];
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
        $locked = array_flip($this->locks->lockedUserIds());

        return User::query()->with(['roles', 'person', 'employee'])
            ->where('is_active', 1)->whereKeyNot($actor->getKey())
            ->where(fn ($q) => $q->where('username', 'like', $like)
                ->orWhereHas('person', fn ($p) => $p->where('display_name', 'like', $like)))
            ->orderBy('username')->limit($limit * 2)->get()
            ->reject(fn (User $u) => isset($locked[$u->getKey()]) || $u->isSuperAdmin())
            ->take($limit)
            ->map(function (User $u): array {
                $branch = $u->employee?->primary_branch_code ? OrgService::branchName((string) $u->employee->primary_branch_code) : null;

                return ['id' => (int) $u->getKey(), 'text' => $u->display_name.' ('.$u->getAttribute('username').')'.($branch ? ' — '.$branch : '')];
            })->values()->all();
    }

    /**
     * Switch the session to $target. Refuses with a code from refusal() (or `reason_required`); on success writes the
     * start audit row, notifies the target and returns ok.
     */
    public function start(User $actor, User $target, string $reason, ?string $returnUrl = null): Result
    {
        $reason = trim($reason);
        $refusal = $this->refusal($actor, $target) ?? (mb_strlen($reason) < 5 ? 'reason_required' : null);
        if ($refusal !== null) {
            return Result::fail('IMPERSONATION_'.strtoupper($refusal), __('iam.impersonation.'.$refusal));
        }

        $startedAt = now();
        session()->put(self::SESSION_KEY, [
            'target_id' => (int) $target->getKey(),
            'by_id' => (int) $actor->getKey(),
            'reason' => mb_substr($reason, 0, 200),
            'started_at' => $startedAt->toIso8601String(),
            'return_url' => $returnUrl,
        ]);
        $this->audit(self::EVENT_STARTED, $actor, $target, ['reason' => $reason]);
        Log::notice('[Impersonation] started', ['by' => $actor->getKey(), 'target' => $target->getKey()]);

        Notify::audience(Audience::users((int) $target->getKey()))->kind('N')
            ->title(__('iam.impersonation.notify_title', ['by' => $actor->display_name]))
            ->body(__('iam.impersonation.notify_body', ['by' => $actor->display_name, 'at' => site_datetime($startedAt), 'reason' => $reason]))
            ->idempotency('impersonation:'.$actor->getKey().':'.$target->getKey().':'.$startedAt->getTimestamp())
            ->send();

        return Result::ok(['target_id' => (int) $target->getKey()], __('iam.impersonation.started', ['name' => $target->display_name]));
    }

    /**
     * The active switch, or null. Ends it (and returns null) when it expired, the feature was switched off or the
     * target is no longer valid; `$endedBecause` then holds the reason code.
     *
     * @return array{target: User, by: User, reason: string, started_at: Carbon, expires_at: Carbon, return_url: ?string}|null
     */
    public function current(?string &$endedBecause = null): ?array
    {
        $data = session()->get(self::SESSION_KEY);
        if (! is_array($data)) {
            return null;
        }
        $target = User::query()->find($data['target_id']);
        $by = User::query()->find($data['by_id']);
        $startedAt = Carbon::parse($data['started_at']);
        $expiresAt = $startedAt->copy()->addMinutes($this->minutes());

        $endedBecause = match (true) {
            ! $this->enabled() => 'setting',
            now()->greaterThanOrEqualTo($expiresAt) => 'expiry',
            ! $target || ! $by || ! $by->isSuperAdmin() || $target->isSuperAdmin()
                || ! $target->getAttribute('is_active') || $this->locks->isLocked($target) => 'target_invalid',
            default => null,
        };
        if ($endedBecause !== null) {
            $this->stop($endedBecause);

            return null;
        }

        return ['target' => $target, 'by' => $by, 'reason' => (string) $data['reason'], 'started_at' => $startedAt,
            'expires_at' => $expiresAt, 'return_url' => $data['return_url'] ?? null];
    }

    /**
     * End the switch: writes the end audit row (with how long it lasted and why it ended) and forgets the session key.
     * `$why` = stop | expiry | logout | setting | target_invalid.
     */
    public function stop(string $why = 'stop'): Result
    {
        $data = session()->pull(self::SESSION_KEY);
        if (! is_array($data)) {
            return Result::ok([], __('iam.impersonation.ended'));
        }
        $by = User::query()->find($data['by_id']);
        $target = User::query()->find($data['target_id']);
        $minutes = (int) Carbon::parse($data['started_at'])->diffInMinutes(now());
        if ($by && $target) {
            $this->audit(self::EVENT_ENDED, $by, $target, ['reason' => $data['reason'], 'ended_by' => $why, 'minutes' => $minutes]);
        }
        Log::notice('[Impersonation] ended', ['by' => $data['by_id'], 'target' => $data['target_id'], 'why' => $why, 'minutes' => $minutes]);

        return Result::ok(['return_url' => $data['return_url'] ?? null, 'why' => $why], __('iam.impersonation.ended'));
    }

    /**
     * One audit row about the target user, made by the superadmin.
     *
     * @param  array<string, mixed>  $values
     */
    private function audit(string $event, User $by, User $target, array $values): void
    {
        app(AuditLogService::class)->record($event, $by, $target, $values, 'impersonation');   // DEC-177
    }
}
