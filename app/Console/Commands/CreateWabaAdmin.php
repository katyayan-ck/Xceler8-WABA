<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\IAM\UserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates (or resets) the WhatsApp team's administrator account: a `superadmin` login, by default `waba-admin`. The
 * password is asked for at run time (or given with --password) and never stored in the repository. Writes go through
 * UserService, the only write path of login accounts.
 *
 *   php artisan waba:admin                         asks for the password
 *   php artisan waba:admin --username=ops-admin    another username
 */
class CreateWabaAdmin extends Command
{
    protected $signature = 'waba:admin {--username=waba-admin : login name} {--password= : password (asked for when left out)}';

    protected $description = 'Create or reset the WhatsApp team administrator (superadmin) account';

    /** Create or update the account, give it the superadmin role and report the result. */
    public function handle(UserService $users): int
    {
        $username = strtolower(trim((string) $this->option('username')));
        $password = (string) ($this->option('password') ?? '');
        if ($password === '') {
            $password = (string) $this->secret('Password for '.$username.' (at least 8 characters)');
            if ($password !== (string) $this->secret('Repeat the password')) {
                $this->error('The passwords do not match.');

                return self::FAILURE;
            }
        }

        $role = Role::query()->where('name', 'superadmin')->where('guard_name', 'web')->first();
        if (! $role) {
            $this->error('The superadmin role is missing: import the database dump first.');

            return self::FAILURE;
        }

        $existing = User::withTrashed()->where('username', $username)->first();
        $user = DB::transaction(function () use ($users, $existing, $username, $password, $role): User {
            if ($existing) {
                $existing->trashed() && $existing->restore();
                $user = $users->update($existing, ['password' => $password, 'is_active' => true]);
            } else {
                $user = $users->create(['username' => $username, 'password' => $password, 'user_type' => 'Emp', 'is_active' => true]);
            }
            /** @var User $user */
            $user->syncRoles([$role]);

            return $user;
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->info(($existing ? 'Updated' : 'Created')." {$user->username} (superadmin). Sign in at ".url(config('backpack.base.route_prefix', 'admin')).'.');

        return self::SUCCESS;
    }
}
