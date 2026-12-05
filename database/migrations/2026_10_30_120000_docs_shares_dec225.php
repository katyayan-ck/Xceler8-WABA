<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-225 (My Docs phase 2): shares of a document, a folder (with everything below it) or a pack with a user,
 * designation, department or org scope, at a level (VIEW previews only, DOWNLOAD, EDIT, MANAGE — DEC-224 #1) and
 * optionally until a date. Written only by `App\Services\Platform\Docs\DocShareService`. Guarded; down() drops the
 * table this migration creates.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_utils_docs_share')) {
            return;
        }
        Schema::create('xlr8_utils_docs_share', function (Blueprint $table) {
            $table->id();
            $table->string('target_type', 10)->comment('DOCUMENT, FOLDER or GROUP (pack)');
            $table->unsignedBigInteger('target_id');
            $table->string('grantee_type', 12)->comment('USER, DESIGNATION, DEPARTMENT or SCOPE');
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('grantee_code', 50)->nullable()->comment('designation / department / scope code');
            $table->string('scope_type', 20)->nullable()->comment('SCOPE only: branch, location, department, division, vertical');
            $table->string('level', 10)->default('VIEW')->comment('VIEW, DOWNLOAD, EDIT, MANAGE');
            $table->date('until')->nullable()->comment('the share lapses after this day');
            $table->string('message', 500)->nullable();
            $table->unsignedBigInteger('shared_by')->nullable()->index();
            $table->timestamps();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->unsignedBigInteger('updated_by')->nullable()->index();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable()->index();
            $table->index(['target_type', 'target_id'], 'xlr8_utils_docs_share_target_idx');
            $table->index(['grantee_type', 'grantee_code'], 'xlr8_utils_docs_share_grantee_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xlr8_utils_docs_share');
    }
};
