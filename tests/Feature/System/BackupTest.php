<?php

namespace Tests\Feature\System;

use App\Jobs\Platform\BackupJob;
use App\Models\User;
use App\Services\System\BackupService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * DEC-191: tiered backups — the owner's retention, only listed backups resolve, and the house-keeping screen's backup /
 * download / restore are superadmin only (restore needs the word RESTORE and runs on the queue). The dump itself
 * (mysqldump) is checked by hand, not here.
 */
class BackupTest extends TestCase
{
    use DatabaseTransactions;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'xl-backup-test-'.uniqid();
        config(['backup.path' => $this->root, 'backup.keep_on_demand' => 10]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    /** A fake backup file of a tier taken at a time. */
    private function fake(string $tier, string $at): string
    {
        $dir = $this->root.DIRECTORY_SEPARATOR.$tier;
        File::ensureDirectoryExists($dir);
        $name = 'xlrm-'.date('Ymd-His', strtotime($at)).'.sql.gz';
        File::put($dir.DIRECTORY_SEPARATOR.$name, 'x');

        return $tier.'/'.$name;
    }

    private function superadmin(): User
    {
        return User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail();
    }

    private function as(User $user): static
    {
        $this->flushSession();
        $this->app['auth']->guard('backpack')->setUser($user);

        return $this;
    }

    public function test_the_retention_keeps_each_tier_until_the_latest_backup_of_the_next_tier_up(): void
    {
        $old6h = [$this->fake('6h', '2026-10-01 06:00'), $this->fake('6h', '2026-10-10 06:00')];
        $kept6h = $this->fake('6h', '2026-10-18 06:00');
        $weekly = [$this->fake('weekly', '2026-10-05 00:30'), $this->fake('weekly', '2026-10-12 00:30')];
        $fortnightly = $this->fake('fortnightly', '2026-10-15 00:45');
        $monthly = [];
        for ($m = 1; $m <= 14; $m++) {
            $monthly[] = $this->fake('monthly', sprintf('2025-%02d-01 01:00', ($m - 1) % 12 + 1).($m > 12 ? ' +1 year' : ''));
        }
        $manual = [];
        for ($i = 1; $i <= 12; $i++) {
            $manual[] = $this->fake('manual', "2026-10-{$i} 12:00");
        }

        $deleted = app(BackupService::class)->prune();

        foreach ([...$old6h, ...$weekly] as $id) {
            $this->assertContains($id, $deleted, "{$id} is older than the next tier's latest backup");
        }
        $this->assertNotContains($kept6h, $deleted, 'a 6-hourly backup after the latest weekly stays');
        $this->assertNotContains($fortnightly, $deleted, 'no monthly yet, so the fortnightly stays');
        $this->assertCount(12, array_filter(app(BackupService::class)->list(), fn ($b) => $b['tier'] === 'monthly'), 'monthly: the newest 12');
        $this->assertCount(10, array_filter(app(BackupService::class)->list(), fn ($b) => $b['tier'] === 'manual'), 'manual: the newest 10');
    }

    public function test_only_a_listed_backup_resolves_and_an_unknown_tier_is_refused(): void
    {
        $id = $this->fake('manual', '2026-10-19 10:00');
        $service = app(BackupService::class);

        $this->assertNotNull($service->find($id));
        $this->assertNull($service->find('../../.env'));
        $this->assertNull($service->find('manual/../../../.env'));
        $this->assertSame('TIER', $service->run('hourly')->code);
    }

    public function test_the_screen_lists_downloads_and_queues_backups_and_restores_for_a_superadmin(): void
    {
        Queue::fake();
        $id = $this->fake('weekly', '2026-10-19 00:30');
        $admin = $this->superadmin();

        $this->as($admin)->get(route('system.house-keeping.index'))->assertOk()->assertSee(basename($id));
        $this->as($admin)->get(route('system.house-keeping.download', ['id' => $id]))->assertOk()->assertDownload(basename($id));
        $this->as($admin)->get(route('system.house-keeping.download', ['id' => '../../.env']))->assertNotFound();

        $this->as($admin)->postJson(route('system.house-keeping.backup'))->assertOk()->assertJsonPath('ok', true);
        Queue::assertPushed(BackupJob::class, fn (BackupJob $job) => $job->restoreId === null && $job->actorId === $admin->id);

        $this->as($admin)->postJson(route('system.house-keeping.restore'), ['id' => $id, 'confirm' => 'yes'])->assertStatus(422);
        $this->as($admin)->postJson(route('system.house-keeping.restore'), ['id' => $id, 'confirm' => 'RESTORE'])->assertOk();
        Queue::assertPushed(BackupJob::class, fn (BackupJob $job) => $job->restoreId === $id);
    }

    public function test_backups_are_superadmin_only(): void
    {
        Queue::fake();
        $id = $this->fake('weekly', '2026-10-19 00:30');
        $user = User::create(['username' => 'bk_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);

        $this->as($user->fresh())->postJson(route('system.house-keeping.backup'))->assertForbidden();
        $this->as($user->fresh())->get(route('system.house-keeping.download', ['id' => $id]))->assertForbidden();
        $this->as($user->fresh())->postJson(route('system.house-keeping.restore'), ['id' => $id, 'confirm' => 'RESTORE'])->assertForbidden();
        Queue::assertNothingPushed();
    }

    /** DEC-218 / U-5: a reference copy holds the masters, pricing, users and IAM tables — never the transactions. */
    public function test_a_reference_copy_lists_only_masters_pricing_users_and_permissions(): void
    {
        $tables = app(BackupService::class)->referenceTables();

        foreach (['xlr8_admin_branch', 'xlr8_vehicle_variant', 'xlr8_vehicle_pricing_snapshots', 'users', 'xlr8_admin_person', 'xlr8_iam_role_has_permissions'] as $table) {
            $this->assertContains($table, $tables);
        }
        foreach (['xlr8_crm_enquiries', 'xlr8_crm_quotations', 'xlr8_booking_master', 'xlr8_booking_amount', 'audits', 'xlr8_system_sessions'] as $table) {
            $this->assertNotContains($table, $tables);
        }
    }

    /** DEC-218 / U-5: the target compares the copy's users with its own before loading it. */
    public function test_the_reference_check_reports_user_ids_that_name_someone_else(): void
    {
        $users = User::query()->withoutGlobalScopes()->orderBy('id')->limit(2)->get(['id', 'username']);
        $id = $this->fake('reference', '2026-10-24 10:00:00');
        File::put($this->root.DIRECTORY_SEPARATOR.str_replace('.sql.gz', '.json', $id), (string) json_encode(['users' => [
            ['id' => $users[0]->id, 'username' => $users[0]->username],
            ['id' => $users[1]->id, 'username' => 'someone_else'],
            ['id' => 99999999, 'username' => 'only_in_copy'],
        ]]));

        $report = app(BackupService::class)->referenceCheck($id);

        $this->assertSame(1, $report['same']);
        $this->assertSame([['id' => $users[1]->id, 'here' => $users[1]->username, 'copy' => 'someone_else']], $report['different']);
        $this->assertSame(1, $report['only_copy']);
        $this->assertNull(app(BackupService::class)->referenceCheck($this->fake('manual', '2026-10-24 10:00:00')), 'not a reference copy');
    }
}
