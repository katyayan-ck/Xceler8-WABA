<?php

namespace Tests\Feature\Platform;

use App\Models\Utilities\Settings\SystemSetting;
use App\Services\Platform\Settings\SettingsService;
use App\Services\SystemSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-207 F-08: the legacy settings reader answers exactly as SettingsService — seeds from config, typed values — and a
 * missing key never stores one caller's default for everyone.
 */
class LegacySettingsReaderTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_legacy_reader_matches_the_settings_service(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('security.impersonation_enabled', false);
        $settings->flushMemo();

        $legacy = app(SystemSettingService::class);

        $this->assertFalse($legacy->get('security.impersonation_enabled', true), 'a bool setting reads as false, not "0"');
        $this->assertSame($settings->get('display.date_format'), $legacy->get('display.date_format'), 'the seed default, as SettingsService');
    }

    public function test_a_missing_key_gives_each_caller_its_own_default(): void
    {
        $key = 'zq.missing_'.uniqid();

        $this->assertSame('first', SystemSetting::get($key, 'first'));
        $this->assertSame('second', SystemSetting::get($key, 'second'), 'the first default is not cached for everyone');
    }
}
