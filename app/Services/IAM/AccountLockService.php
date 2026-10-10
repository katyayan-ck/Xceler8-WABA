<?php

namespace App\Services\IAM;

use App\Models\IAM\AccountLock;
use App\Models\User;
use App\Services\Platform\Notify\Audience;
use App\Support\Facades\Notify;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Persistent account lock (S4, DEC-100). The admin sign-in first locks for a few minutes (Laravel throttle,
 * `security.admin_login_max_attempts` / `_lock_minutes`); after `security.admin_account_lock_attempts` wrong passwords in
 * a row (0 = off) the account itself locks until an admin unlocks it on Org → Users. The lock is a row in
 * `xlr8_iam_account_lock` (`locked_until` = UNTIL_UNLOCKED); holders of `org.user.ed` (who may unlock)
 * get an alert.
 *
 *   $locks->recordFailure($user);   // true when this failure locked the account
 *   $locks->isLocked($user);  $locks->unlock($user, $adminId);  $locks->lockedUserIds();
 */
class AccountLockService
{
    /** `reason` of a lock set by repeated wrong passwords. */
    public const REASON = 'ADMIN_LOGIN_FAILURES';

    /** `locked_until` of a lock that lasts until an admin lifts it (the column is a TIMESTAMP, max 2038). */
    public const UNTIL_UNLOCKED = '2037-12-31 23:59:59';

    /** Who is alerted about a lock (and may lift it). */
    public const UNLOCK_PERMISSION = 'org.user.ed';

    /** Consecutive wrong passwords are counted for this long (seconds). */
    private const COUNT_TTL = 86400;

    /** True while the user has an account lock whose `locked_until` is in the future (S4, DEC-100). */
    public function isLocked(User $user): bool
    {
        return AccountLock::query()->where('user_id', $user->id)->where('locked_until', '>', now())->exists();
    }

    /**
     * Ids of the users locked now (for the user list).
     *
     * @return list<int>
     */
    public function lockedUserIds(): array
    {
        return AccountLock::query()->where('locked_until', '>', now())->distinct()->pluck('user_id')
            ->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Count a wrong password; locks the account (and alerts) when the setting's count is reached. */
    public function recordFailure(User $user): bool
    {
        $limit = (int) setting('security.admin_account_lock_attempts', 0);
        if ($limit <= 0 || $user->isSuperAdmin() || $this->isLocked($user)) {
            return false;
        }
        $key = $this->counterKey($user);
        $count = (int) Cache::get($key, 0) + 1;
        Cache::put($key, $count, self::COUNT_TTL);
        if ($count < $limit) {
            return false;
        }
        $this->lock($user, $count);

        return true;
    }

    /** A successful sign-in starts the count again. */
    public function clearFailures(User $user): void
    {
        Cache::forget($this->counterKey($user));
    }

    /** Lift every active lock of the user (the rows are soft-deleted, so the history stays). */
    public function unlock(User $user, ?int $actorId = null): bool
    {
        $locks = AccountLock::query()->where('user_id', $user->id)->where('locked_until', '>', now())->get();
        foreach ($locks as $lock) {
            $lock->delete();
        }
        $this->clearFailures($user);
        if ($locks->isNotEmpty()) {
            Log::notice('Account unlocked', ['user_id' => $user->id, 'unlocked_by' => $actorId]);
        }

        return $locks->isNotEmpty();
    }

    private function lock(User $user, int $failures): void
    {
        AccountLock::query()->create(['user_id' => $user->id, 'locked_until' => self::UNTIL_UNLOCKED, 'reason' => self::REASON]);
        Log::warning('Account locked after repeated wrong passwords', ['user_id' => $user->id, 'failures' => $failures]);

        $recipients = User::permission(self::UNLOCK_PERMISSION)->where('is_active', 1)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($recipients !== []) {
            Notify::audience(Audience::users($recipients))->kind('A')->about('USER', $user->id)
                ->title(__('org.notify.account_locked_title', ['user' => (string) $user->getAttribute('username')]))
                ->body(__('org.notify.account_locked_body', ['user' => (string) $user->getAttribute('username'), 'count' => $failures]))
                ->send();
        }
    }

    private function counterKey(User $user): string
    {
        return 'admin_login_failures:'.$user->id;
    }
}
