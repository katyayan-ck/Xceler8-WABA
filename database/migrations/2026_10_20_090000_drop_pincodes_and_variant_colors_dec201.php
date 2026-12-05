<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-198 / DEC-201 (owner 19-10 / 20-10): PIN look-ups come from the India Post API through PostalService, and a
 * variant's colours are rows of `xlr8_vehicle_variant` — the pincode master and the variant-colour link table are no
 * longer read by any code and are dropped (owner approved, rows included; the pre-deploy backup keeps them).
 * down() re-creates the two empty structures.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['bmpl_pincodes', 'variant_colors'] as $table) {
            if (Schema::hasTable($table)) {
                Schema::drop($table);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('bmpl_pincodes')) {
            Schema::create('bmpl_pincodes', function (Blueprint $table) {
                $table->integer('id');
                $table->integer('status')->default(1);
                $table->timestamp('created_at')->useCurrent();
                $table->integer('created_by')->default(1);
                $table->timestamp('updated_at')->nullable()->useCurrentOnUpdate();
                $table->integer('updated_by')->nullable();
                $table->timestamp('deleted_at')->nullable();
                $table->integer('deleted_by')->nullable();
                $table->string('name', 150);
                $table->enum('level', ['STATE', 'DISTRICT', 'TEHSIL', 'POSTOFFICE']);
                $table->integer('pincode');
                $table->integer('parent');
            });
        }
        if (! Schema::hasTable('variant_colors')) {
            Schema::create('variant_colors', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('variant_id')->index('idx_vc_variant');
                $table->unsignedBigInteger('color_id')->index('idx_vc_color');
                $table->timestamps();
                $table->timestamp('deleted_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable()->index('idx_vc_created_by');
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->unsignedBigInteger('deleted_by')->nullable();
            });
        }
    }
};
