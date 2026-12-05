<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Org\UsersWorkbook\UsersWorkbookService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Dry run of the users workbook (Users → Bulk import): every row goes through the real save — `UserRowService`, the same
 * rules — inside one transaction that is rolled back, so nothing is written. Writes a CSV with one line per row that would
 * fail or warn (sheet row, Emp Code, status, the reasons) and prints the reasons grouped, so HR can fix the workbook in one
 * pass and check again (report item A21, 18-10-2026).
 *
 *   php artisan users:import-check docs/inputs/Data_Emp-users-import.xlsx
 *   php artisan users:import-check users.xlsx --out=storage/app/users-check.csv
 *
 * The CSV can hold e-mail addresses quoted in a reason: keep it with the workbook (personal data), never in git.
 */
class UsersImportCheckCommand extends Command
{
    protected $signature = 'users:import-check {file : The users workbook (Users sheet)} {--out= : CSV path (default: next to the workbook, -check.csv)}';

    protected $description = 'Dry-run the users workbook import (nothing saved) and list what blocks each row';

    /** Run the check; exit 1 when any row would fail. */
    public function handle(UsersWorkbookService $workbook): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        DB::beginTransaction();
        try {
            $result = $workbook->import($file);
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error('The workbook could not be read: '.$e->getMessage());

            return self::FAILURE;
        }
        DB::rollBack();   // a dry run: nothing is kept

        $out = (string) ($this->option('out') ?: preg_replace('/\.xlsx?$/i', '', $file).'-check.csv');
        $handle = fopen($out, 'w');
        if ($handle === false) {
            $this->error("Cannot write {$out}");

            return self::FAILURE;
        }
        fputcsv($handle, ['Sheet row', 'Emp Code', 'Result', 'Reasons']);
        $reasons = [];
        foreach ($result['rows'] as $row) {
            if ($row['messages'] === [] && $row['status'] !== 'failed') {
                continue;
            }
            fputcsv($handle, [$row['row'], $row['emp_code'], $row['status'], implode(' | ', $row['messages'])]);
            foreach ($row['messages'] as $message) {
                // group by the reason's wording without the values (codes, names, addresses)
                $key = $row['status'].': '.trim((string) preg_replace(["/'[^']*'/", '/"[^"]*"/', '/\b[A-Z0-9_\-]{3,}\b/', '/\S+@\S+/'], ['…', '…', '…', '…'], $message));
                $reasons[$key] = ($reasons[$key] ?? 0) + 1;
            }
        }
        fclose($handle);

        $s = $result['summary'];
        $this->table(['Rows', 'Would create', 'Would update', 'Skipped', 'Would fail'],
            [[count($result['rows']), $s['created'], $s['updated'], $s['skipped'], $s['failed']]]);
        arsort($reasons);
        $this->table(['Reason (grouped)', 'Rows'], array_map(fn ($k, $n) => [$k, $n], array_keys($reasons), $reasons));
        $this->info("Per-row list: {$out} (nothing was saved)");

        return $s['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
