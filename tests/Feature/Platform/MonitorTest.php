<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Models\Utilities\Noty\Alert;
use App\Services\Platform\MonitorService;
use App\Services\Platform\Settings\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Mockery;
use Mockery\MockInterface;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * DEC-114 (to-do 3.6 O5): hourly health checks find failed jobs, a stuck queue, a full disk and an error burst; alerts go
 * once a day to the holders of `monitor.alert_permission`, and only while `monitor.alerts_enabled` is on.
 */
class MonitorTest extends TestCase
{
    use DatabaseTransactions;

    /** A snapshot with every figure healthy. */
    private const HEALTHY = [
        'failed_last_hour' => 0, 'failed_last_day' => 0, 'failed_total' => 3, 'queue_pending' => 2, 'queue_oldest_minutes' => 4,
        'disk_free_percent' => 60.0, 'disk_free_gb' => 120.0, 'db_size_mb' => 900.0, 'log_errors_last_hour' => 1,
    ];

    /** A monitor whose snapshot() returns $snap, the rest real. */
    private function monitorReturning(array $snap): MonitorService
    {
        /** @var MonitorService&MockInterface $monitor */
        $monitor = Mockery::mock(MonitorService::class, [app(SettingsService::class)])->makePartial();
        $monitor->shouldReceive('snapshot')->andReturn($snap);

        return $monitor;
    }

    public function test_each_threshold_is_reported_only_when_it_is_crossed(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('monitor.queue_max_wait_minutes', 30);
        $settings->set('monitor.disk_free_min_pct', 10);
        $settings->set('monitor.errors_per_hour_max', 20);
        $monitor = app(MonitorService::class);

        $this->assertSame([], $monitor->problems(self::HEALTHY));

        $sick = ['failed_last_hour' => 2, 'queue_oldest_minutes' => 31, 'disk_free_percent' => 9.5, 'log_errors_last_hour' => 21] + self::HEALTHY;
        $this->assertSame(['failed_jobs', 'queue_backlog', 'disk_low', 'log_errors'], array_column($monitor->problems($sick), 'code'));

        $edge = ['queue_oldest_minutes' => 30, 'disk_free_percent' => 10.0, 'log_errors_last_hour' => 20] + self::HEALTHY;
        $this->assertSame([], $monitor->problems($edge), 'exactly at a threshold is still healthy');
    }

    public function test_alerts_go_once_a_day_to_permission_holders_and_never_while_switched_off(): void
    {
        Permission::findOrCreate('utl.supp.ad', 'web');
        $holder = User::query()->where('is_active', 1)->firstOrFail();
        $holder->givePermissionTo('utl.supp.ad');
        $settings = app(SettingsService::class);
        $settings->set('monitor.alert_permission', 'utl.supp.ad');
        $monitor = $this->monitorReturning(['failed_last_hour' => 1] + self::HEALTHY);
        $alerts = fn () => Alert::query()->where('user_id', $holder->id)->where('title', 'like', 'System health:%')->count();

        $settings->set('monitor.alerts_enabled', false);
        $this->assertSame(0, $monitor->alert());
        $this->assertSame(0, $alerts());

        $settings->set('monitor.alerts_enabled', true);
        $this->assertSame(1, $monitor->alert());
        $this->assertSame(1, $alerts());

        $monitor->alert();   // the next hour, same problem, same day
        $this->assertSame(1, $alerts(), 'one alert per problem per day');
    }

    public function test_the_log_error_count_covers_only_the_last_hour(): void
    {
        $real = storage_path();
        $temp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'xl-monitor-'.uniqid();
        File::ensureDirectoryExists($temp.DIRECTORY_SEPARATOR.'logs');
        $this->app->useStoragePath($temp);
        try {
            $old = now()->subHours(2)->format('Y-m-d H:i:s');
            $recent = now()->subMinutes(5)->format('Y-m-d H:i:s');
            File::put($temp.'/logs/laravel-'.now()->toDateString().'.log', implode("\n", [
                "[{$old}] production.ERROR: too old",
                "[{$recent}] production.ERROR: counted",
                "[{$recent}] production.CRITICAL: counted",
                "[{$recent}] production.WARNING: not an error",
                '  #0 stack line production.ERROR: not a log entry',
            ])."\n");

            $this->assertSame(2, app(MonitorService::class)->snapshot()['log_errors_last_hour']);
        } finally {
            $this->app->useStoragePath($real);
            File::deleteDirectory($temp);
        }
    }

    public function test_the_health_route_checks_the_database(): void
    {
        $this->get('/up')->assertOk();
    }
}
