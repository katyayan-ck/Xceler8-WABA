<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-291 (owner 24-11): the WhatsApp Business (WABA) module — ported from the WABA team's fork
 * (`waba-marketing-module`, migrations 2026_11_14_* / 2026_11_22_*) and adapted to the project rules: tables
 * `xlr8_waba_*`, references by code (account / template / campaign / conversation codes, the enquiry reference `XENQ-{id}` (`enquiry_ref`),
 * the saved filter's name, the replying user's `username`), no foreign keys, audit columns on the master tables. The
 * fork's internal chat / mentions tables are not created — internal notes and @mentions use the platform Chat + Notify.
 * Also the module WABA (response-code number 26), its processes (WACC accounts, WTPL templates, WCAM campaigns, WINB
 * inbox, WDSH dashboard) and permissions. Every step is guarded; down() drops the tables and the rows.
 */
return new class extends Migration
{
    /** process code => name */
    private const PROCESSES = [
        'WACC' => 'WhatsApp accounts (WABA master)',
        'WTPL' => 'WhatsApp templates',
        'WCAM' => 'WhatsApp campaigns',
        'WINB' => 'WhatsApp inbox',
        'WDSH' => 'WhatsApp dashboard',
    ];

    /** permission => [process, description] */
    private const PERMISSIONS = [
        'waba.wacc.mg' => ['WACC', 'WhatsApp accounts: add, edit, verify and delete WhatsApp Business accounts and their API keys.'],
        'waba.wtpl.mg' => ['WTPL', 'WhatsApp templates: create, submit for approval, sync and delete.'],
        'waba.wcam.mg' => ['WCAM', 'WhatsApp campaigns: create from a filter, Excel or pasted contacts, test, launch, schedule and cancel.'],
        'waba.winb.mg' => ['WINB', 'WhatsApp inbox: read customer messages and reply (text inside 24 hours, templates any time).'],
        'waba.wdsh.vw' => ['WDSH', 'WhatsApp dashboard: campaign and reply figures.'],
    ];

    /** Create the tables, the module, its processes and permissions. */
    public function up(): void
    {
        $audit = function (Blueprint $t): void {
            $t->timestamps();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->unsignedBigInteger('deleted_by')->nullable();
            $t->softDeletes();
        };

        if (! Schema::hasTable('xlr8_waba_accounts')) {
            Schema::create('xlr8_waba_accounts', function (Blueprint $t) use ($audit) {
                $t->id();
                $t->string('code', 20)->unique()->comment('business key, e.g. WA0001');
                $t->string('name', 150);
                $t->string('provider', 12)->default('JSCORETECH')->comment('META (Cloud API) / JSCORETECH (wa.jscoretech.com)');
                $t->string('display_phone', 20)->comment('the business number customers see');
                $t->string('phone_number_id', 64)->nullable()->comment('Meta phone number ID');
                $t->string('waba_id', 64)->nullable()->comment('WhatsApp Business Account ID');
                $t->text('access_token')->comment('API key / system-user token, encrypted');
                $t->string('app_id', 64)->nullable()->comment('Meta app ID (sample media for media-header templates)');
                $t->text('app_secret')->nullable()->comment('encrypted; checks the webhook signature when set');
                $t->string('api_version', 10)->default('v23.0');
                $t->string('webhook_verify_token', 100)->nullable();
                $t->string('verified_name', 150)->nullable();
                $t->string('quality_rating', 20)->nullable();
                $t->timestamp('last_verified_at')->nullable();
                $t->boolean('is_active')->default(true);
                $audit($t);
                $t->index('phone_number_id');
            });
        }

        if (! Schema::hasTable('xlr8_waba_templates')) {
            Schema::create('xlr8_waba_templates', function (Blueprint $t) use ($audit) {
                $t->id();
                $t->string('code', 20)->unique()->comment('business key, e.g. WT000001');
                $t->string('account_code', 20)->comment('xlr8_waba_accounts.code');
                $t->string('name', 512)->comment('template name: lower case, digits, underscores');
                $t->string('language', 15);
                $t->string('category', 20)->comment('MARKETING / UTILITY / AUTHENTICATION');
                $t->string('parameter_format', 12)->default('POSITIONAL')->comment('POSITIONAL {{1}} or NAMED {{name}}');
                $t->string('header_type', 10)->default('NONE')->comment('NONE / TEXT / IMAGE / VIDEO / DOCUMENT');
                $t->string('header_text', 60)->nullable();
                $t->string('header_example', 255)->nullable();
                $t->string('header_media_path', 500)->nullable()->comment('sample media on the public disk');
                $t->text('header_handle')->nullable()->comment('Meta upload handle of the sample media');
                $t->text('body_text');
                $t->json('body_examples')->nullable();
                $t->string('footer_text', 60)->nullable();
                $t->json('buttons')->nullable()->comment('[{type, text, url?, phone_number?, example?}]');
                $t->string('meta_template_id', 64)->nullable();
                $t->string('status', 20)->default('DRAFT')->comment('DRAFT / PENDING / APPROVED / REJECTED / PAUSED / DISABLED');
                $t->string('rejection_reason', 500)->nullable();
                $t->json('meta_components')->nullable();
                $t->timestamp('submitted_at')->nullable();
                $t->timestamp('synced_at')->nullable();
                $audit($t);
                $t->index(['account_code', 'name', 'language']);
                $t->index('meta_template_id');
            });
        }

        if (! Schema::hasTable('xlr8_waba_campaigns')) {
            Schema::create('xlr8_waba_campaigns', function (Blueprint $t) use ($audit) {
                $t->id();
                $t->string('code', 20)->unique()->comment('business key, e.g. WC2026000001');
                $t->string('account_code', 20);
                $t->string('template_code', 20);
                $t->string('name', 150);
                $t->string('status', 20)->default('DRAFT')->comment('DRAFT / SCHEDULED / RUNNING / COMPLETED / CANCELLED / FAILED');
                $t->string('contact_source', 10)->comment('EXCEL / PASTE / ENQUIRY (a saved enquiry filter)');
                $t->string('enquiry_filter_name', 100)->nullable()->comment('xlr8_crm_enquiry_filters.name when contact_source = ENQUIRY');
                $t->json('columns')->nullable();
                $t->json('variable_map')->nullable();
                $t->string('header_media_url', 1000)->nullable();
                $t->string('header_media_id', 100)->nullable();
                $t->string('header_media_name', 255)->nullable();
                $t->timestamp('scheduled_at')->nullable();
                $t->timestamp('started_at')->nullable();
                $t->timestamp('completed_at')->nullable();
                foreach (['total', 'sent', 'delivered', 'read', 'replied', 'failed', 'skipped', 'invalid'] as $counter) {
                    $t->unsignedInteger($counter.'_count')->default(0);
                }
                $t->string('last_error', 500)->nullable();
                $audit($t);
                $t->index(['status', 'scheduled_at']);
            });
        }

        if (! Schema::hasTable('xlr8_waba_campaign_recipients')) {
            Schema::create('xlr8_waba_campaign_recipients', function (Blueprint $t) {
                $t->id();
                $t->string('campaign_code', 20);
                $t->string('phone', 20)->comment('digits with country code, no +');
                $t->string('name', 150)->nullable();
                $t->json('data')->nullable();
                $t->string('enquiry_ref', 30)->nullable()->comment('the enquiry reference XENQ-{id} the contact came from or opened');
                $t->string('status', 15)->default('PENDING')->comment('PENDING / SENDING / SENT / DELIVERED / READ / FAILED / SKIPPED');
                $t->string('claim_token', 36)->nullable()->comment('the worker run that claimed the row');
                $t->unsignedTinyInteger('attempts')->default(0);
                $t->string('wa_message_id', 100)->nullable();
                $t->string('error_code', 20)->nullable();
                $t->string('error_message', 500)->nullable();
                foreach (['sent', 'delivered', 'read', 'replied', 'failed'] as $at) {
                    $t->timestamp($at.'_at')->nullable();
                }
                $t->timestamps();
                $t->unique(['campaign_code', 'phone']);
                $t->index(['campaign_code', 'status']);
                $t->index('wa_message_id');
                $t->index('claim_token');
                $t->index('enquiry_ref');
            });
        }

        if (! Schema::hasTable('xlr8_waba_conversations')) {
            Schema::create('xlr8_waba_conversations', function (Blueprint $t) {
                $t->id();
                $t->string('code', 24)->unique()->comment('business key, e.g. WV00000001');
                $t->string('account_code', 20);
                $t->string('phone', 20)->comment('customer number: digits with country code, no +');
                $t->string('name', 150)->nullable()->comment('WhatsApp profile name');
                $t->string('enquiry_ref', 30)->nullable()->comment('the enquiry reference XENQ-{id} this chat belongs to');
                $t->string('campaign_code', 20)->nullable()->comment('the campaign the customer answered');
                $t->string('link_status', 12)->nullable()->comment('LINKED / UNMATCHED / ERROR');
                $t->string('link_kind', 10)->nullable()->comment('MOM 4: FRESH (enquiry opened from the reply) / EXISTING (the number already had one)');
                $t->string('link_note', 255)->nullable();
                $t->string('last_message_preview', 255)->nullable();
                $t->string('last_direction', 3)->nullable()->comment('IN / OUT');
                $t->timestamp('last_message_at')->nullable();
                $t->timestamp('last_inbound_at')->nullable()->comment('opens the 24-hour customer-service window');
                $t->unsignedInteger('unread_count')->default(0);
                $t->timestamps();
                $t->softDeletes();
                $t->unique(['account_code', 'phone']);
                $t->index('last_message_at');
                $t->index('enquiry_ref');
                $t->index('phone');
            });
        }

        if (! Schema::hasTable('xlr8_waba_messages')) {
            Schema::create('xlr8_waba_messages', function (Blueprint $t) {
                $t->id();
                $t->string('conversation_code', 24);
                $t->string('account_code', 20);
                $t->string('direction', 3)->comment('IN / OUT');
                $t->string('type', 20)->comment('text, image, video, audio, document, sticker, location, button, interactive, reaction, template …');
                $t->text('body')->nullable();
                $t->string('media_id', 100)->nullable();
                $t->string('media_mime', 100)->nullable();
                $t->string('media_name', 255)->nullable();
                $t->string('wa_message_id', 100)->nullable();
                $t->string('status', 15)->comment('RECEIVED / SENT / DELIVERED / READ / FAILED');
                $t->string('error_message', 500)->nullable();
                $t->string('campaign_code', 20)->nullable();
                $t->string('template_name', 512)->nullable();
                $t->string('sent_by', 50)->nullable()->comment('users.username of the user who replied');
                $t->json('payload')->nullable();
                $t->timestamps();
                $t->index(['conversation_code', 'id']);
                $t->unique(['account_code', 'direction', 'wa_message_id'], 'xlr8_waba_messages_account_dir_wamid_unique');
            });
        }

        $now = now();
        if (Schema::hasTable('xlr8_iam_module') && ! DB::table('xlr8_iam_module')->where('code', 'WABA')->exists()) {
            DB::table('xlr8_iam_module')->insert(['code' => 'WABA', 'name' => 'WhatsApp Business',
                'description' => 'WhatsApp accounts, templates, campaigns, inbox and dashboard (DEC-291)', 'is_active' => 1,
                'created_at' => $now, 'updated_at' => $now]);
        }
        if (Schema::hasTable('xlr8_iam_process')) {
            foreach (self::PROCESSES as $code => $name) {
                if (! DB::table('xlr8_iam_process')->where('code', $code)->exists()) {
                    DB::table('xlr8_iam_process')->insert(['module_code' => 'WABA', 'code' => $code, 'name' => $name,
                        'description' => $name.' (DEC-291)', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
        if (Schema::hasTable('xlr8_iam_permissions')) {
            foreach (self::PERMISSIONS as $name => [$process, $description]) {
                if (! DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->exists()) {
                    DB::table('xlr8_iam_permissions')->insert(['name' => $name, 'guard_name' => 'web', 'module_code' => 'WABA',
                        'process_code' => $process, 'description' => $description, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Drop the tables, the permissions, processes and module. */
    public function down(): void
    {
        foreach (['xlr8_waba_messages', 'xlr8_waba_conversations', 'xlr8_waba_campaign_recipients', 'xlr8_waba_campaigns',
            'xlr8_waba_templates', 'xlr8_waba_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
        if (Schema::hasTable('xlr8_iam_permissions')) {
            $ids = DB::table('xlr8_iam_permissions')->whereIn('name', array_keys(self::PERMISSIONS))->where('guard_name', 'web')->pluck('id');
            DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('xlr8_iam_model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('xlr8_iam_permissions')->whereIn('id', $ids)->delete();
        }
        if (Schema::hasTable('xlr8_iam_process')) {
            DB::table('xlr8_iam_process')->whereIn('code', array_keys(self::PROCESSES))->delete();
        }
        if (Schema::hasTable('xlr8_iam_module')) {
            DB::table('xlr8_iam_module')->where('code', 'WABA')->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
