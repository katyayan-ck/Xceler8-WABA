<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Keyword masters and values (DEC-193): the owner's latest keyword master plus the keywords the code reads, from
 * `database/seeders/data/keywords.json`, through the keyword entity services (add or update by code; parents linked
 * by code). Replaces the old hard-coded list, which the file covers.
 *
 * Run: php artisan db:seed --class=KeywordKeyvalueSeeder   (same as: php artisan seed:initial --only=keywords)
 */
class KeywordKeyvalueSeeder extends Seeder
{
    /** Seed the keyword masters and values. */
    public function run(): void
    {
        $this->command->call('seed:initial', ['--only' => ['keywords'], '--force' => true]);
    }
}
