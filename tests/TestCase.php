<?php

namespace Tests;

use App\Jobs\Vehicle\Pricing\RecalculateAffectedJob;
use App\Models\Utilities\Settings\SystemSetting;
use App\Services\OrgService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Bus;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** The only database tests may run against (the project testing rules). */
    private const TEST_DATABASE = 'xlrm_testing';

    /**
     * Boot the application and refuse to go on unless it is the test environment on the test database. A cached config
     * (`php artisan config:cache`) makes Laravel ignore phpunit.xml's environment, so tests would silently run against
     * the real local database (06-10-2026: it happened after a config:cache for BUG-231).
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $database = (string) $app['config']->get('database.connections.'.$app['config']->get('database.default').'.database');
        if ($app['config']->get('app.env') !== 'testing' || $database !== self::TEST_DATABASE) {
            throw new RuntimeException(sprintf(
                'Tests refused: env "%s" on database "%s" (expected testing / %s). The config is probably cached — run '
                .'`php artisan config:clear`, and do not use config:cache on a machine that runs the tests.',
                (string) $app['config']->get('app.env'), $database, self::TEST_DATABASE,
            ));
        }

        return $app;
    }

    /**
     * The per-request memos (W7) are static: a web request or queue job starts fresh, but tests share one PHP process,
     * so each test starts with them empty — otherwise a value set inside a rolled-back test would leak into the next.
     */
    protected function setUp(): void
    {
        parent::setUp();
        OrgService::flushMemo();
        SystemSetting::flushMemo();
        if (! $this->runsPricingRecalculation) {
            // the sync test queue would run the debounced recalculation of every affected vehicle inside the request
            // (minutes on the full price data of the test copy); the marks are still recorded (PricingRecalcService)
            Bus::fake([RecalculateAffectedJob::class]);
        }
    }

    /**
     * Whether a master save in this test class runs the automatic pricing recalculation at the end of the request (the
     * pricing tests that check it set this). Tests calling `PricingRecalcService::run()` directly need not.
     */
    protected bool $runsPricingRecalculation = false;
}
