<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-212: overrides of the form / field labels of `resources/lang/{locale}/{group}.php` (`fields.*` keys), edited on
 * Utilities → Form labels and applied over the language file at runtime. Written only through `LabelOverrideService`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_utils_label_overrides')) {
            return;
        }
        Schema::create('xlr8_utils_label_overrides', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 10)->default('en');
            $table->string('group', 50)->comment('language file name, e.g. booking');
            $table->string('key', 191)->comment('dotted key in the file, e.g. fields.branch_code');
            $table->string('label', 255);
            $table->timestamps();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->unsignedBigInteger('updated_by')->nullable()->index();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable()->index();
            $table->unique(['locale', 'group', 'key'], 'xlr8_utils_label_overrides_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xlr8_utils_label_overrides');
    }
};
