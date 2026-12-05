<?php

namespace Tests\Feature\Platform;

use App\Jobs\Platform\QueueHeartbeatJob;
use App\Services\Platform\PreflightService;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * DEC-112 (to-do 3.5): `app:preflight` fails a server that would leak errors or silently drop work — debug on, sync
 * queue, no scheduler / worker heartbeat — and `--strict` turns a FAIL into exit code 1 for a manual go / no-go.
 */
class PreflightTest extends TestCase
{
    private string $realStorage;

    private string $tempStorage;

    /** Heartbeat stamps go to a throw-away storage folder, so the real stamps are never touched. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->realStorage = storage_path();
        $this->tempStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'xl-preflight-'.uniqid();
        foreach (['app', 'logs', 'framework'] as $dir) {
            File::ensureDirectoryExists($this->tempStorage.DIRECTORY_SEPARATOR.$dir);
        }
        $this->app->useStoragePath($this->tempStorage);
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->realStorage);
        File::deleteDirectory($this->tempStorage);
        parent::tearDown();
    }

    /** @return array<string, array{check: string, status: string, detail: string}> */
    private function checks(): array
    {
        return collect(app(PreflightService::class)->checks())->keyBy('check')->all();
    }

    public function test_heartbeats_fail_when_missing_or_stale_and_pass_when_fresh(): void
    {
        $rows = $this->checks();
        $this->assertSame('FAIL', $rows['Scheduler (cron)']['status']);
        $this->assertSame('FAIL', $rows['Queue worker']['status']);

        PreflightService::beat(PreflightService::SCHEDULER_HEARTBEAT);
        (new QueueHeartbeatJob)->handle();
        $rows = $this->checks();
        $this->assertSame('PASS', $rows['Scheduler (cron)']['status']);
        $this->assertSame('PASS', $rows['Queue worker']['status']);

        $this->travel(16)->minutes();
        $rows = $this->checks();
        $this->assertSame('FAIL', $rows['Scheduler (cron)']['status'], 'older than 5 minutes');
        $this->assertSame('FAIL', $rows['Queue worker']['status'], 'older than 15 minutes');
    }

    public function test_a_server_with_debug_on_or_a_sync_queue_fails(): void
    {
        config(['app.env' => 'production', 'app.debug' => true, 'queue.default' => 'sync']);
        $rows = $this->checks();

        $this->assertSame('FAIL', $rows['Debug mode']['status']);
        $this->assertSame('FAIL', $rows['Queue connection']['status']);
        $this->assertTrue(app(PreflightService::class)->failed(array_values($rows)));

        config(['app.debug' => false, 'queue.default' => 'database']);
        $rows = $this->checks();
        $this->assertSame('PASS', $rows['Debug mode']['status']);
        $this->assertSame('PASS', $rows['Queue connection']['status']);
    }

    /** BUG-244: a config cache older than a config file is reported (it silently ran without the Login As middleware). */
    public function test_a_config_cache_older_than_a_config_file_is_reported(): void
    {
        $cache = $this->tempStorage.DIRECTORY_SEPARATOR.'config-cache.php';
        file_put_contents($cache, '<?php return [];');
        $preflight = app(PreflightService::class);

        touch($cache, time() + 3600);
        $this->assertNull($preflight->configNewerThanCache($cache), 'a cache newer than every config file is fresh');

        touch($cache, 1000);
        $this->assertNotNull($preflight->configNewerThanCache($cache), 'an old cache names the changed config file');
    }

    /** BUG-244: the stale-cache notice is a local-machine aid only — never rendered on UAT / production (or in tests). */
    public function test_the_stale_config_notice_never_renders_outside_local(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('', trim(view('admin.partials.dev-config-stale')->render()));
    }

    public function test_strict_exits_with_failure_only_when_a_check_fails(): void
    {
        $this->artisan('app:preflight')->assertSuccessful();
        $this->artisan('app:preflight --strict')->assertFailed();   // no heartbeats in the temp storage
    }
}
