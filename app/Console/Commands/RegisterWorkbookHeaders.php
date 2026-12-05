<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Workbook\SheetAliases;
use Illuminate\Console\Command;

/**
 * DEC-215: creates the header-registry rows of the workbooks whose columns are defined in code (users workbook,
 * accessories, power sheet, foundation masters), so their other accepted titles can be edited on Utilities → Workbook
 * headers. Idempotent: existing rows and their aliases are kept. The screen does the same when it is opened by a
 * `utl.settings.mg` holder; run this after a deploy to have them ready.
 *
 *   php artisan workbook:register-headers
 */
class RegisterWorkbookHeaders extends Command
{
    protected $signature = 'workbook:register-headers';

    protected $description = 'Register the code-defined workbook columns in the header registry (DEC-215)';

    /** `workbook:register-headers`: create the missing registry rows and report how many. */
    public function handle(): int
    {
        $created = SheetAliases::register();
        $this->info("{$created} column(s) registered; ".count(SheetAliases::catalogue()).' code-defined sheet(s) in the registry.');

        return self::SUCCESS;
    }
}
