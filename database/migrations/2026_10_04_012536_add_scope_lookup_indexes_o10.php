<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O10 (performance): indexes for the columns the data-scope filter and lookups read that had none — the enquiry
 * vehicle-scope columns (segment / model / variant, DEC-071), the VOTF lookup (`oem_otf_no`, OrgService), the hyperlocal
 * list (`source_code`) and the OTF booking links scoped by DEC-099 (`x8_enq_no`, `x8_booking_no`). Each was a full scan
 * of ~60k enquiries. Additive only; an index is skipped when its table or column is missing, or it already exists.
 */
return new class extends Migration
{
    /** table => [index name => columns] */
    private const INDEXES = [
        'xlr8_crm_enquiries' => [
            'idx_enq_scope_segment' => ['segment_code'],
            'idx_enq_scope_model' => ['model_code'],
            'idx_enq_scope_variant' => ['variant_code'],
            'idx_enq_oem_otf_no' => ['oem_otf_no'],
            'idx_enq_source_code' => ['source_code'],
        ],
        'xlr8_crm_booking' => [
            'idx_otf_x8_enq_no' => ['x8_enq_no'],
            'idx_otf_x8_booking_no' => ['x8_booking_no'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($indexes as $name => $columns) {
                if ($this->hasIndex($table, $name) || ! Schema::hasColumns($table, $columns)) {
                    continue;
                }
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (array_keys($indexes) as $name) {
                if ($this->hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn (array $index) => $index['name'] === $name);
    }
};
