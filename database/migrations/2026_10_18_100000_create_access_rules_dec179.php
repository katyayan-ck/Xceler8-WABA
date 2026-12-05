<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-179 (owner 18-10-2026): the access map — an admin route's permission check changed at runtime without code.
 * One active rule per route: the permissions that open it (any one of them). No rule = the code's own check applies.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_iam_access_rule')) {
            return;
        }
        Schema::create('xlr8_iam_access_rule', function (Blueprint $table) {
            $table->id();
            $table->string('route_name', 191)->unique();
            $table->json('permissions');
            $table->string('note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xlr8_iam_access_rule');
    }
};
