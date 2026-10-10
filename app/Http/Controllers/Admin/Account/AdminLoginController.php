<?php

namespace App\Http\Controllers\Admin\Account;

use App\Models\User;
use App\Services\IAM\AccountLockService;
use Backpack\CRUD\app\Http\Controllers\Auth\LoginController;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Backpack's admin login with its lockout limits taken from site settings (N4, DEC-095 #28):
 * `security.admin_login_max_attempts` wrong passwords lock the login for `security.admin_login_lock_minutes`
 * (defaults 5 / 1 — Backpack's own values). On top (S4, DEC-100): `security.admin_account_lock_attempts` wrong passwords
 * in a row lock the account itself until an admin unlocks it (`AccountLockService`); a locked account cannot sign in
 * even with the right password. Bound in place of Backpack's controller in `AppServiceProvider`, so the package routes
 * stay as they are.
 */
class AdminLoginController extends LoginController
{
    /** Set when the sign-in was refused because the account is locked. */
    private bool $refusedAsLocked = false;

    /** Wrong passwords allowed before the login is locked. */
    public function maxAttempts(): int
    {
        return max(1, (int) setting('security.admin_login_max_attempts'));
    }

    /** Lock length in minutes. */
    public function decayMinutes(): int
    {
        return max(1, (int) setting('security.admin_login_lock_minutes'));
    }

    /** A locked account is refused before the password is checked. */
    protected function attemptLogin(Request $request)
    {
        $user = $this->userFor($request);
        if ($user && app(AccountLockService::class)->isLocked($user)) {
            $this->refusedAsLocked = true;

            return false;
        }

        return parent::attemptLogin($request);
    }

    /** Count the wrong password; answer with the lock message once the account is (or becomes) locked. */
    protected function sendFailedLoginResponse(Request $request)
    {
        $user = $this->userFor($request);
        if ($this->refusedAsLocked || ($user && app(AccountLockService::class)->recordFailure($user))) {
            throw ValidationException::withMessages([$this->username() => [__('org.account_locked')]]);
        }

        return parent::sendFailedLoginResponse($request);
    }

    /** A successful sign-in clears the wrong-password count. */
    protected function authenticated(Request $request, $user)
    {
        if ($user instanceof User) {
            app(AccountLockService::class)->clearFailures($user);
        }

        return null;
    }

    private function userFor(Request $request): ?User
    {
        $name = (string) $request->input($this->username(), '');

        return $name === '' ? null : User::query()->where($this->username(), $name)->first();
    }
}
