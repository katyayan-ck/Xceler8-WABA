<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Utils\KeyvalueMergeService;
use App\Support\Audit\QueuedAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * DEC-280: `keyvalues:merge-duplicates` lists the identical key values per keyword (the same value, case, spacing and
 * punctuation ignored) with the rows that reference each duplicate — read-only by default. `--apply` moves the
 * references to the main value and soft-deletes the duplicates (only keywords registered in
 * `config/keyvalue_references.php`). Safe to run on stage / production; every run writes its plan or result to
 * storage/app/keyvalue-merge/.
 *
 *   php artisan keyvalues:merge-duplicates                       # plan, every keyword
 *   php artisan keyvalues:merge-duplicates --keyword=SEGMENT     # plan, one keyword
 *   php artisan keyvalues:merge-duplicates --apply --actor=1     # merge, audited under user 1
 */
class MergeDuplicateKeyvaluesCommand extends Command
{
    protected $signature = 'keyvalues:merge-duplicates
        {--keyword=* : Only these keywords (repeat the option for several)}
        {--apply : Move the references and remove the duplicates}
        {--actor=1 : User id the changes are audited under}';

    protected $description = 'Find and merge identical key values (DEC-280) — plan by default, --apply to merge';

    /** Print the plan; with --apply, merge the registered keywords. */
    public function handle(KeyvalueMergeService $merges): int
    {
        $keywords = array_values(array_filter((array) $this->option('keyword'))) ?: null;
        $stamp = now()->format('Ymd-His');
        Storage::disk('local')->makeDirectory('keyvalue-merge');

        $plan = $merges->plan($keywords);
        Storage::disk('local')->put("keyvalue-merge/plan-$stamp.json", json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        if ($plan['groups'] === []) {
            $this->info('No identical key values found.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($plan['groups'] as $g) {
            foreach ($g['duplicates'] as $d) {
                $refs = $d['references'] === [] ? '—' : implode(', ', array_map(fn ($k, $n) => "$k: $n", array_keys($d['references']), $d['references']));
                $rows[] = [$g['keyword'], $d['code'].' ('.$d['value'].')', $g['main']['code'].' ('.$g['main']['value'].')', $refs, $g['registered'] ? 'merge' : 'skip — not registered'];
            }
        }
        $this->table(['Keyword', 'Duplicate', 'Merged into', 'References moved', 'Action'], $rows);
        if ($plan['skipped'] !== []) {
            $this->warn('Skipped (their code columns are not listed in config/keyvalue_references.php): '.implode(', ', $plan['skipped']));
        }

        if (! $this->option('apply')) {
            $this->info("Plan only — add --apply to merge (plan saved: storage/app/keyvalue-merge/plan-$stamp.json).");

            return self::SUCCESS;
        }

        $result = QueuedAudit::run((int) $this->option('actor'), fn () => $merges->merge($keywords));
        Storage::disk('local')->put("keyvalue-merge/result-$stamp.json", json_encode($result->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->info($result->message);

        return self::SUCCESS;
    }
}
