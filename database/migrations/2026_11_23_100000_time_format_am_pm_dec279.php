<?php

use App\Services\Platform\Settings\SettingsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-301 (owner 21-11: "time fixed into AM / PM", everywhere): the site time format `display.time_format` becomes
 * `h:i A` (e.g. 02:30 PM) — through the settings service, so the change is audited like a change on Utilities →
 * Settings. Every date-time shown (site_datetime(), the date pickers, Backpack date columns) follows it.
 * down() restores the 24-hour `H:i`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_utils_system_setting')) {
            app(SettingsService::class)->set('display.time_format', 'h:i A');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_utils_system_setting')) {
            app(SettingsService::class)->set('display.time_format', 'H:i');
        }
    }
};
