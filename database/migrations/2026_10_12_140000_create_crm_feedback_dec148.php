<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-148: CRM feedback surveys — `xlr8_crm_feedback` (one row per call: the survey answers, or the call outcome when
 * the customer was not reached; pre-sales concern columns) and IAM process `SLS.FDBK` with `sls.fdbk.vw` / `.cr` /
 * `.ed`, granted to superadmin only. Guarded and idempotent; down() drops only what this migration added.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'sls.fdbk.vw' => 'See the CRM feedback work-lists, the answers and the pre-sales concerns (Sales).',
        'sls.fdbk.cr' => 'Call customers and record CRM feedback surveys (Sales).',
        'sls.fdbk.ed' => 'Close pre-sales concerns raised by feedback (Sales).',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_crm_feedback')) {
            Schema::create('xlr8_crm_feedback', function (Blueprint $table) {
                $table->id();
                $table->string('survey', 30)->comment('ENQUIRY, TEST_DRIVE, BOOKING_CANCELLATION, POST_DELIVERY');
                $table->string('subject_type', 20)->comment('ENQUIRY, TEST_DRIVE, BOOKING');
                $table->unsignedBigInteger('subject_id');
                $table->string('subject_ref', 60)->nullable()->comment('enquiry / test-drive / booking number shown to users');
                $table->string('customer_name', 200)->nullable();
                $table->string('mobile', 15)->nullable();
                $table->string('branch_code', 25)->nullable()->index();
                $table->string('location_code', 100)->nullable()->index();
                $table->string('call_outcome', 20)->comment('CONNECTED, NOT_REACHABLE, CALL_BACK, DECLINED');
                $table->string('rating', 20)->nullable();
                $table->unsignedTinyInteger('nps_score')->nullable();
                $table->string('nps_category', 10)->nullable()->comment('DETRACTOR, PASSIVE, PROMOTER');
                $table->string('satisfaction', 30)->nullable();
                $table->json('reasons')->nullable();
                $table->string('referral_name', 150)->nullable();
                $table->string('referral_mobile', 15)->nullable();
                $table->string('referral_email', 150)->nullable();
                $table->string('referral_model', 150)->nullable();
                $table->text('remarks')->nullable();
                $table->boolean('concern')->default(false)->index()->comment('pre-sales concern (DEC-148)');
                $table->string('concern_status', 10)->nullable()->comment('OPEN, CLOSED');
                $table->text('concern_remarks')->nullable();
                $table->dateTime('concern_closed_at')->nullable();
                $table->unsignedBigInteger('concern_closed_by')->nullable();
                $table->unsignedBigInteger('user_id')->comment('the CRE who called');
                $table->dateTime('answered_at');
                $table->unsignedSmallInteger('survey_version')->default(1);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['survey', 'subject_type', 'subject_id'], 'crm_feedback_subject_idx');
                $table->index(['concern', 'concern_status'], 'crm_feedback_concern_idx');
            });
        }

        if (Schema::hasTable('xlr8_iam_permissions') && Schema::hasTable('xlr8_iam_process')) {
            $now = now();
            if (! DB::table('xlr8_iam_process')->where('module_code', 'SLS')->where('code', 'FDBK')->exists()) {
                DB::table('xlr8_iam_process')->insert(['module_code' => 'SLS', 'code' => 'FDBK', 'name' => 'CRM Feedback',
                    'description' => 'CRM feedback surveys and pre-sales concerns', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
            $superadmin = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');
            foreach (self::PERMISSIONS as $name => $description) {
                $row = ['name' => $name, 'guard_name' => 'web', 'module_code' => 'SLS', 'process_code' => 'FDBK', 'created_at' => $now, 'updated_at' => $now];
                if (Schema::hasColumn('xlr8_iam_permissions', 'description')) {
                    $row['description'] = $description;
                }
                $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id')
                    ?? DB::table('xlr8_iam_permissions')->insertGetId($row);
                if ($superadmin && ! DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->where('role_id', $superadmin)->exists()) {
                    DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $superadmin]);
                }
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_iam_permissions')) {
            foreach (array_keys(self::PERMISSIONS) as $name) {
                $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id');
                if ($id) {
                    DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->delete();
                    DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->delete();
                    DB::table('xlr8_iam_permissions')->where('id', $id)->delete();
                }
            }
            DB::table('xlr8_iam_process')->where('module_code', 'SLS')->where('code', 'FDBK')->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
        Schema::dropIfExists('xlr8_crm_feedback');   // created by this migration (new table, not a live one)
    }
};
