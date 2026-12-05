<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-255 (owner 14-11): the "Insurance Co." sheet's Sequence (blank = the first company is the default, ROUND_ROBIN =
 * per user in Quotation / OTF) on `ins_defaults`, its header (alias "Sequene", the owner's spelling) and the per-user
 * rotation table written only by `InsRotationService`. Guarded; down() removes what it adds.
 */
return new class extends Migration
{
    private const DEFAULTS = 'xlr8_vehicle_pricing_ins_defaults';

    private const ROTATION = 'xlr8_vehicle_pricing_ins_rotation';

    private const HEADERS = 'xlr8_vehicle_pricing_sheet_headers';

    public function up(): void
    {
        if (Schema::hasTable(self::DEFAULTS) && ! Schema::hasColumn(self::DEFAULTS, 'sequence')) {
            Schema::table(self::DEFAULTS, function (Blueprint $table) {
                $table->string('sequence', 20)->nullable()->after('priority')->comment('DEC-255: blank = first company, ROUND_ROBIN = per user');
            });
        }
        if (! Schema::hasTable(self::ROTATION)) {
            Schema::create(self::ROTATION, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('model_code', 30);
                $table->string('permit', 30)->comment('insurance permit');
                $table->string('last_company', 40)->comment('the default company the user was last given');
                $table->timestamps();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->softDeletes();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->unique(['user_id', 'model_code', 'permit'], 'xlr8_vp_ins_rotation_user_scope_uq');
            });
        }
        if (Schema::hasTable(self::HEADERS) && ! DB::table(self::HEADERS)->where('sheet_code', 'INSU_COMPANY')->where('field_code', 'sequence')->exists()) {
            DB::table(self::HEADERS)->insert(['sheet_code' => 'INSU_COMPANY', 'field_code' => 'sequence', 'label' => 'Sequence',
                'aliases' => json_encode(['Sequene', 'Seq', 'Default Sequence']), 'data_type' => 'string', 'is_required' => 0, 'sort_order' => 25,
                'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::HEADERS)) {
            DB::table(self::HEADERS)->where('sheet_code', 'INSU_COMPANY')->where('field_code', 'sequence')->delete();
        }
        if (Schema::hasTable(self::ROTATION) && DB::table(self::ROTATION)->count() === 0) {
            Schema::drop(self::ROTATION);   // only while it holds no user's rotation (a live table is never dropped)
        }
        if (Schema::hasColumn(self::DEFAULTS, 'sequence')) {
            Schema::table(self::DEFAULTS, fn (Blueprint $table) => $table->dropColumn('sequence'));
        }
    }
};
