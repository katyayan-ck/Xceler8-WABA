<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-216 / finding D-21 (owner 24-10 "clean-up to codes"): `purchase_type`, `purchase_type_crm` and `fin_mode` held the
 * keyword code in some rows and its name in others; `stage` held several spellings of one stage. One pass per distinct
 * value: a value that matches a keyword code or name (case and punctuation ignored) is rewritten to the code
 * (`PURCHASE_TYPE`, `FIN_MODE`) or, for `stage`, to the `ENQ_STAGE` name (Title case, DEC-171). Unknown values stay.
 * The changes are counted per column in the migration output. down() is a no-op: the old spellings carried no meaning
 * of their own (the lists matched both).
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: bool}> column => [keyword, write the name instead of the code] */
    private const COLUMNS = [
        'purchase_type' => ['PURCHASE_TYPE', false],
        'purchase_type_crm' => ['PURCHASE_TYPE', false],
        'fin_mode' => ['FIN_MODE', false],
        'stage' => ['ENQ_STAGE', true],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_crm_enquiries') || ! Schema::hasTable('xlr8_utils_keyvalue')) {
            return;
        }
        $norm = fn (string $v): string => (string) preg_replace('/[^a-z0-9]+/', '', strtolower($v));
        foreach (self::COLUMNS as $column => [$keyword, $asName]) {
            if (! Schema::hasColumn('xlr8_crm_enquiries', $column)) {
                continue;
            }
            $targets = [];
            foreach (DB::table('xlr8_utils_keyvalue')->where('keyword_code', $keyword)->whereNull('deleted_at')->get(['code', 'value']) as $kv) {
                $target = $asName ? (string) $kv->value : (string) $kv->code;
                $targets[$norm((string) $kv->code)] = $target;
                $targets[$norm((string) $kv->value)] = $target;
            }
            $changed = 0;
            foreach (DB::table('xlr8_crm_enquiries')->whereNotNull($column)->where($column, '!=', '')->distinct()->pluck($column) as $value) {
                $target = $targets[$norm((string) $value)] ?? null;
                if ($target !== null && $target !== $value) {
                    $changed += DB::table('xlr8_crm_enquiries')->where($column, $value)->update([$column => $target]);
                }
            }
            if ($changed > 0 && app()->runningInConsole()) {
                fwrite(STDOUT, "  D-21: {$column} — {$changed} row(s) normalised".PHP_EOL);
            }
        }
    }

    public function down(): void
    {
        // no-op: the earlier mixed spellings carried no meaning of their own
    }
};
