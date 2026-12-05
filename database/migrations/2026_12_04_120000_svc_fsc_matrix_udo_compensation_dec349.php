<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-349 (owner 04-12): three more sheets of the Service Business Data workbook (28-11 Sarathi file) — FSC AMT MATRIX,
 * Udo Free Service Claim, Compensation claim — each a table with the six audit columns and the OEM bookkeeping columns;
 * and the Concerns sheet's CCCF Code on the service concerns. down() drops the three tables (created here) and the column.
 */
return new class extends Migration
{
    private const CONCERNS = 'xlr8_oem_svc_concerns';

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_oem_svc_fsc_matrix')) {
            Schema::create('xlr8_oem_svc_fsc_matrix', function (Blueprint $t) {
                $t->id();
                $t->string('model', 100)->nullable()->comment('FSC AMT MATRIX "Model" (the RO Open model name)');
                $t->decimal('pdi_amount', 15, 2)->nullable();
                $t->decimal('first_free_service', 15, 2)->nullable();
                $t->decimal('second_free_service', 15, 2)->nullable();
                $t->decimal('third_free_service', 15, 2)->nullable();
                $this->bookkeeping($t);
                $t->index('model');
            });
        }
        if (! Schema::hasTable('xlr8_oem_svc_udo_claims')) {
            Schema::create('xlr8_oem_svc_udo_claims', function (Blueprint $t) {
                $t->id();
                $t->string('claim_no', 30)->nullable();
                $t->date('claim_date')->nullable();
                $t->string('claim_status', 30)->nullable();
                $t->string('ro_number', 30)->nullable();
                $t->string('model', 60)->nullable();
                $t->string('credit_note_no', 30)->nullable();
                $t->date('credit_note_date')->nullable();
                foreach (['credit_amount', 'part_base', 'part_gst', 'part_total', 'labour_base', 'labour_gst', 'labour_total', 'claim_amount'] as $money) {
                    $t->decimal($money, 15, 2)->nullable();
                }
                $this->bookkeeping($t);
                $t->index('claim_no');
                $t->index('ro_number');
            });
        }
        if (! Schema::hasTable('xlr8_oem_svc_compensation_claims')) {
            Schema::create('xlr8_oem_svc_compensation_claims', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('serial_no')->nullable();
                $t->string('ro_number', 30)->nullable();
                $t->integer('days')->nullable();
                $t->string('rtgs_utr_no', 40)->nullable();
                $t->date('rtgs_date')->nullable();
                $t->decimal('rtgs_amount', 15, 2)->nullable();
                $t->decimal('gst', 15, 2)->nullable();
                $t->string('ccm_approval_mail', 20)->nullable();
                $t->string('neft_rtgs_copy', 20)->nullable();
                $t->decimal('claim_amount', 15, 2)->nullable();
                $t->string('request_no', 30)->nullable();
                $t->date('request_date')->nullable();
                $t->string('request_month', 40)->nullable();
                $t->date('ccm_date')->nullable();
                $t->date('rccm_date')->nullable();
                $t->date('zh_date')->nullable();
                $t->string('credit_note_no', 30)->nullable();
                $t->date('credit_note_date')->nullable();
                $t->decimal('credit_amount', 15, 2)->nullable();
                $t->string('credit_month', 60)->nullable();
                $t->decimal('tds', 15, 2)->nullable();
                $t->string('neft_rtgs_copy_attachment', 255)->nullable();
                $t->text('remarks')->nullable();
                $this->bookkeeping($t);
                $t->index('ro_number');
            });
        }
        if (Schema::hasTable(self::CONCERNS) && ! Schema::hasColumn(self::CONCERNS, 'cccf_code')) {
            Schema::table(self::CONCERNS, function (Blueprint $t) {
                $t->string('cccf_code', 30)->nullable()->after('dms_case_no')->comment('DEC-349: Concerns "CCCF Code"');
                $t->index('cccf_code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::CONCERNS) && Schema::hasColumn(self::CONCERNS, 'cccf_code')) {
            Schema::table(self::CONCERNS, function (Blueprint $t) {
                $t->dropIndex(['cccf_code']);
                $t->dropColumn('cccf_code');
            });
        }
        // created by this migration (DEC-349) — nothing else writes them
        Schema::dropIfExists('xlr8_oem_svc_compensation_claims');
        Schema::dropIfExists('xlr8_oem_svc_udo_claims');
        Schema::dropIfExists('xlr8_oem_svc_fsc_matrix');
    }

    /** The OEM bookkeeping columns (branch / location, import log, source row) and the six audit columns. */
    private function bookkeeping(Blueprint $t): void
    {
        $t->string('branch_code', 25)->nullable();
        $t->string('dealer_channel', 20)->nullable();
        $t->string('location_code', 25)->nullable();
        $t->unsignedBigInteger('import_log_id')->nullable();
        $t->unsignedInteger('source_row')->nullable();
        $t->timestamp('created_at')->nullable();
        $t->unsignedBigInteger('created_by')->nullable();
        $t->timestamp('updated_at')->nullable();
        $t->unsignedBigInteger('updated_by')->nullable();
        $t->softDeletes();
        $t->unsignedBigInteger('deleted_by')->nullable();
        $t->index('import_log_id');
    }
};
