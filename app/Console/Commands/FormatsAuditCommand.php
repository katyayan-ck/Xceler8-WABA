<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Utils\FormatAuditService;
use App\Support\Formats\CodeFormat;
use Illuminate\Console\Command;

/**
 * DEC-217 B-14 (to-do 1.13): report the stored codes that break their family in the code-format registry. Exits 1 when
 * any is found, so it can run after a deploy or an import: `php artisan formats:audit`.
 */
class FormatsAuditCommand extends Command
{
    protected $signature = 'formats:audit';

    protected $description = 'Report stored codes that break the code-format registry';

    /** Print one line per family and the offending values. */
    public function handle(FormatAuditService $audit): int
    {
        $report = $audit->run();
        $this->table(['Family', 'Rule', 'Rows', 'Breaking', 'Examples'], collect($report)->map(fn (array $r, string $family) => [
            $family, CodeFormat::describe($family), $r['rows'], count($r['bad']), implode(', ', array_slice($r['bad'], 0, 5)),
        ])->values()->all());
        $bad = array_sum(array_map(fn (array $r) => count($r['bad']), $report));
        $bad === 0 ? $this->info('Every stored code fits its format.') : $this->error("{$bad} stored codes break their format.");

        return $bad === 0 ? self::SUCCESS : self::FAILURE;
    }
}
