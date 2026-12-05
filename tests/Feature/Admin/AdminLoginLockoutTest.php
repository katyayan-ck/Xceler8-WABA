<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\IAM\AccountLockService;
use App\Services\Platform\Settings\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * N4 (DEC-095 #28): the admin login locks after `security.admin_login_max_attempts` wrong passwords.
 */
class AdminLoginLockoutTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_admin_login_locks_after_the_configured_number_of_wrong_passwords(): void
    {
        $user = User::query()->where('is_active', 1)->firstOrFail();
        app(SettingsService::class)->set('security.admin_login_max_attempts', 2);
        $wrong = ['username' => $user->username, 'password' => 'not-the-password-'.uniqid()];

        foreach ([1, 2] as $attempt) {
            $this->from('/admin/login')->post('/admin/login', $wrong)->assertSessionHasErrors('username');
            $this->assertStringNotContainsString('Too many', (string) session('errors')->first('username'), "attempt {$attempt}");
        }

        $this->from('/admin/login')->post('/admin/login', $wrong)->assertSessionHasErrors('username');
        $this->assertStringContainsString('Too many', (string) session('errors')->first('username'));
    }

    /** S4 (DEC-100): wrong passwords in a row lock the account until an admin unlocks it; then the user signs in again. */
    public function test_repeated_wrong_passwords_lock_the_account_until_an_admin_unlocks_it(): void
    {
        $password = 'Right-Pass-'.uniqid();
        $user = User::create(['username' => 'lock_test_'.uniqid(), 'password' => bcrypt($password), 'user_type' => 'Emp', 'is_active' => 1]);
        app(SettingsService::class)->set('security.admin_login_max_attempts', 50);   // keep the timed lockout out of the way
        app(SettingsService::class)->set('security.admin_account_lock_attempts', 3);
        $wrong = ['username' => $user->username, 'password' => 'wrong-'.uniqid()];

        foreach ([1, 2, 3] as $attempt) {
            $this->from('/admin/login')->post('/admin/login', $wrong)->assertSessionHasErrors('username');
        }
        $this->assertStringContainsString('locked', (string) session('errors')->first('username'));
        $this->assertTrue(app(AccountLockService::class)->isLocked($user));

        // the right password is refused while locked
        $this->from('/admin/login')->post('/admin/login', ['username' => $user->username, 'password' => $password])
            ->assertSessionHasErrors('username');
        $this->assertGuest('backpack');

        // a user admin unlocks it from Org → Users
        $admin = User::create(['username' => 'lock_admin_'.uniqid(), 'password' => bcrypt('x'), 'user_type' => 'Emp', 'is_active' => 1]);
        Permission::firstOrCreate(['name' => 'org.user.ed', 'guard_name' => 'web']);
        $admin->givePermissionTo('org.user.ed');
        $this->app['auth']->guard('backpack')->setUser($admin);
        $this->post(route('org.user.unlock', ['id' => $user->id]))->assertRedirect();
        $this->assertFalse(app(AccountLockService::class)->isLocked($user));

        $this->app['auth']->guard('backpack')->logout();
        $this->flushSession();
        $this->from('/admin/login')->post('/admin/login', ['username' => $user->username, 'password' => $password])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user, 'backpack');
    }
}
