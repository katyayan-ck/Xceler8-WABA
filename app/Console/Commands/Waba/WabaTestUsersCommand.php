<?php

namespace App\Console\Commands\Waba;

use App\Models\IAM\Role;
use App\Models\User;
use App\Services\IAM\UserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * `waba:test-users` (DEC-355, from the WABA edition of 16-11): create or reset one test login per team — Sales, FSC,
 * CRM, CRE, Insurance and CEO — each holding only that team's designation (role), so the menu and screens show what the
 * team sees. Real employees' accounts are never touched. New random passwords on every run (or one shared --password),
 * written to a git-ignored file (default TEST-ACCOUNTS.local.md), never to the repository.
 *
 *   php artisan waba:test-users                       new random passwords → TEST-ACCOUNTS.local.md
 *   php artisan waba:test-users --password=Secret123  the same password for every account
 *   php artisan waba:test-users --disable             switch the test accounts off after testing
 */
class WabaTestUsersCommand extends Command
{
    /** @var array<string, array{0: string, 1: string}> username => [team, designation code] */
    public const ACCOUNTS = [
        'waba-test-sales' => ['Sales team (Sales Manager)', 'SLS_MGR'],
        'waba-test-fsc' => ['FSC — field sales consultant (Sales Consultant)', 'SLS_CONS'],
        'waba-test-crm' => ['CRM team (Customer Relationship Manager)', 'CRM'],
        'waba-test-cre' => ['CRM team (Customer Relationship Executive)', 'CRE'],
        'waba-test-insurance' => ['Insurance team (Insurance Manager)', 'INS_MGR'],
        'waba-test-ceo' => ['CEO', 'CEO'],
    ];

    protected $signature = 'waba:test-users {--password= : one password for every account (default: a random one each)}
        {--file=TEST-ACCOUNTS.local.md : where the usernames and passwords are written (git-ignored)} {--disable : deactivate the test accounts}';

    protected $description = 'Create or reset the per-team test logins (Sales, FSC, CRM, CRE, Insurance, CEO) — DEC-355';

    /**
     * Create / reset (or deactivate) the accounts and write the credentials file.
     */
    public function handle(UserService $users): int
    {
        if ($this->option('disable')) {
            foreach (User::query()->whereIn('username', array_keys(self::ACCOUNTS))->get() as $user) {
                $users->update($user, ['is_active' => false]);
            }
            $this->info('Test accounts deactivated.');

            return self::SUCCESS;
        }

        $shared = (string) ($this->option('password') ?? '');
        if ($shared !== '' && strlen($shared) < 8) {
            $this->error('The password needs at least 8 characters.');

            return self::FAILURE;
        }

        $rows = [];
        foreach (self::ACCOUNTS as $username => [$team, $code]) {
            $role = Role::query()->where('code', $code)->where('guard_name', 'web')->first();
            if (! $role) {
                $this->warn("Skipped {$username}: designation {$code} is not in this database.");

                continue;
            }
            $password = $shared !== '' ? $shared : Str::password(14, symbols: false);
            $existing = User::withTrashed()->where('username', $username)->first();
            DB::transaction(function () use ($users, $existing, $username, $password, $role): void {
                if ($existing) {
                    if ($existing->trashed()) {
                        $users->restore($existing);   // through the entity service (DEC-177)
                    }
                    $user = $users->update($existing, ['password' => $password, 'is_active' => true]);
                } else {
                    $user = $users->create(['username' => $username, 'password' => $password, 'user_type' => 'Emp', 'is_active' => true]);
                }
                /** @var User $user */
                $user->syncRoles([$role]);
            });
            $rows[] = [$team, (string) $role->name, $username, $password];
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $url = url((string) config('backpack.base.route_prefix', 'admin'));
        $lines = [
            '# Test logins (local file, never commit or share in public)', '',
            'Created by `php artisan waba:test-users` on '.now()->format('d-m-Y H:i').'. Sign in at '.$url.'.',
            'Each account holds only its team\'s designation (role), so the menu shows what that team sees. Run the command',
            'again for new passwords; `php artisan waba:test-users --disable` switches the accounts off after testing.', '',
            '| Team | Designation | Username | Password |', '|---|---|---|---|',
        ];
        foreach ($rows as [$team, $designation, $username, $password]) {
            $lines[] = "| {$team} | {$designation} | `{$username}` | `{$password}` |";
        }
        $file = base_path((string) $this->option('file'));
        file_put_contents($file, implode(PHP_EOL, $lines).PHP_EOL);

        $this->table(['Team', 'Designation', 'Username'], array_map(fn (array $r) => array_slice($r, 0, 3), $rows));
        $this->info(count($rows).' test account(s) ready; passwords written to '.$file.'.');

        return self::SUCCESS;
    }
}
