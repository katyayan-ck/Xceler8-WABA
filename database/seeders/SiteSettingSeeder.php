<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Site settings (DEC-193): the stored settings of 19-10-2026 from `database/seeders/data/site-settings.json` (and the
 * branding logo) through SettingsService; every other setting keeps its `config/platform.php` default. Replaces the
 * old version, which wrote obsolete SITE_IDENTITY / SITE_SETTINGS / PRICING keyword values nothing reads.
 *
 * Run: php artisan db:seed --class=SiteSettingSeeder   (same as: php artisan seed:initial --only=settings)
 */
class SiteSettingSeeder extends Seeder
{
    /** Seed the site settings. */
    public function run(): void
    {
        $this->command->call('seed:initial', ['--only' => ['settings'], '--force' => true]);
    }
}
