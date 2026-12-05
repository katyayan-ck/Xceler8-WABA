<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-123 (lite): saved enquiry filter combinations, shared with every enquiry viewer and read by the WhatsApp
 * campaign module through EnquiryAudienceService::forSaved().
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_crm_enquiry_filters')) {
            return;
        }

        Schema::create('xlr8_crm_enquiry_filters', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->json('filters');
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
        Schema::dropIfExists('xlr8_crm_enquiry_filters');
    }
};
