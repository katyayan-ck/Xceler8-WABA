<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Every initial-seed step from the owner's source data (DEC-193) — the seeder form of `php artisan seed:initial`,
 * which it runs (with --force) so the report and log are the same.
 *
 * Run: php artisan db:seed --class=InitialDataSeeder
 */
class InitialDataSeeder extends Seeder
{
    /** Run every step of the initial seed. */
    public function run(): void
    {
        $this->command->call('seed:initial', ['--force' => true]);
    }
}
