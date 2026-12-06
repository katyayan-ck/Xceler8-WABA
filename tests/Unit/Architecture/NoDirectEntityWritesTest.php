<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * DEC-177 (owner 18-10, extends DEC-050): every table a person, import, API or job writes has ONE write path — its entity
 * service (`App\Support\Entity\EntityService` subclass). This ratchet counts direct writes outside the entity services:
 * `Model::create / forceCreate / insert / insertGetId / insertOrIgnore / upsert / updateOrCreate / firstOrCreate /
 * updateOrInsert / destroy / truncate`, and `->save() / ->update([...]) / ->update($array) / ->delete() / ->forceDelete()
 * / ->restore() / ->insert() / ->upsert() / ->increment() / ->decrement() / ->updateOrCreate() / ->firstOrCreate()`
 * plus a relation's `…()->create(`. A call TO an entity service is not counted (its `update($model, $data)` takes two
 * arguments; `app(XService::class)->create(…)` is skipped). A static `X::create(` counts only when X is a model of
 * `app/Models` (or self / static), so `CarbonImmutable::create` or a Firebase message builder is not a write.
 *
 * The legacy writes are listed per file in `direct-writes-baseline.json` (to-do 1.61 moves them into services). A file
 * may never gain a write, a new file may never add one, and a converted file must lower its count. Refresh after
 * converting (it refuses to raise a count):
 *
 *   UPDATE_DIRECT_WRITES_BASELINE=1 php artisan test --compact tests/Unit/Architecture/NoDirectEntityWritesTest.php
 *
 * Not scanned: the entity services (`extends …EntityService`) and `app/Support/Entity`, migrations, tests (arranging
 * test data). A class that is the single writer of its own engine records (logs, counters, outbox — DEC-177) still
 * counts here until it is reviewed; such a reviewed class is listed in SOLE_WRITERS with its tables.
 */
class NoDirectEntityWritesTest extends TestCase
{
    /** Scanned roots, relative to the project root. */
    private const ROOTS = ['app', 'routes', 'database/seeders'];

    /**
     * Reviewed single writers of their own engine records (DEC-177, DEC-061 "one service is the only writer of its
     * tables"): path => the tables it owns. Reviewed 18-10: every write line of each file touches only these tables, and no
     * other file creates rows in them. Not listed (still counted, to move into their owner): the Noty model methods,
     * SendOutboxMessageJob / SendPushNotificationJob, PowerSheetImportService (rule deletes), KycHistoryMaskingService,
     * the legacy SystemSetting model.
     */
    private const SOLE_WRITERS = [
        'app/Services/Platform/Approval/ApprovalService.php' => 'xlr8_approval_request, xlr8_approval_counter, xlr8_approval_event',
        'app/Services/Platform/Chat/ChatService.php' => 'xlr8_utils_comm_master, xlr8_utils_comm_thread, xlr8_utils_comm_subscription',
        'app/Services/Platform/Comms/ContactService.php' => 'xlr8_comm_consent, xlr8_comm_suppression',
        'app/Services/Platform/Comms/Drivers/SandboxDriver.php' => 'xlr8_comm_sandbox',
        'app/Services/Platform/Comms/Drivers/SandboxTelephonyDriver.php' => 'xlr8_comm_sandbox',
        'app/Services/Platform/Comms/OutboxService.php' => 'xlr8_comm_outbox, xlr8_comm_webhook_event',
        'app/Services/Platform/Comms/SmsService.php' => 'xlr8_comm_otp',
        'app/Services/Platform/Comms/TelephonyService.php' => 'xlr8_comm_call',
        'app/Services/Platform/Docs/DocsService.php' => 'xlr8_utils_docs_document, xlr8_utils_docs_access, xlr8_utils_docs_group',
        'app/Services/Platform/Docs/DocFolderService.php' => 'xlr8_utils_docs_folder, xlr8_utils_docs_document (folder_id only)',   // DEC-224
        'app/Services/Platform/Docs/DocShareService.php' => 'xlr8_utils_docs_share',   // DEC-225
        'app/Services/Platform/Help/HelpUsageService.php' => 'xlr8_utils_help_usage',
        'app/Services/Platform/Help/SupportRequestService.php' => 'xlr8_utils_support_request',
        'app/Services/Platform/Notify/NotifyService.php' => 'xlr8_utils_noty_dispatch, xlr8_utils_noty_notification, xlr8_utils_noty_alert, xlr8_utils_noty_master, xlr8_utils_noty_message',
        'app/Services/Platform/Settings/SettingsService.php' => 'xlr8_utils_system_setting, xlr8_utils_setting_scope, xlr8_utils_system_setting_audit',
        'app/Services/Platform/Task/TaskService.php' => 'xlr8_utils_task, xlr8_utils_task_person',
        'app/Services/Platform/Templates/TemplateService.php' => 'xlr8_comm_template, xlr8_comm_template_version',
        'app/Services/Platform/Ticket/TicketService.php' => 'xlr8_utils_ticket, xlr8_utils_ticket_person, xlr8_utils_ticket_counter',
        // engine owners reviewed 18-10 (second batch)
        // DEC-291 (24-11): the WABA module — each service is the only writer of its tables
        'app/Services/Waba/WabaAccountService.php' => 'xlr8_waba_accounts',
        'app/Services/Waba/WabaTemplateService.php' => 'xlr8_waba_templates',
        'app/Services/Waba/WabaCampaignService.php' => 'xlr8_waba_campaigns, xlr8_waba_campaign_recipients',
        'app/Services/Waba/WabaInboxService.php' => 'xlr8_waba_conversations, xlr8_waba_messages',
        'app/Services/Sales/Chat/RecordChatService.php' => 'xlr8_sales_chat_reads (DEC-360, per-user read markers of the record chat)',
        // DEC-345 (29-11): GPS ingest — positions (append-only, purge) and the GPS status columns of a device (last_*)
        'app/Services/Fleet/Gps/GpsEventService.php' => 'xlr8_flt_positions, xlr8_flt_devices (last_* GPS status columns only)',
        'app/Services/AuthService.php' => 'xlr8_iam_otp_token, xlr8_iam_otp_attempt_log, xlr8_iam_device_session, personal_access_tokens',
        'app/Services/FirebaseService.php' => 'xlr8_iam_user_device_token',
        'app/Services/IAM/WebSessionService.php' => 'xlr8_iam_web_session',
        'app/Services/IAM/AccountLockService.php' => 'xlr8_iam_account_lock',
        'app/Services/IAM/AuditLogService.php' => 'audits (hand-written rows; owen-it writes those of Auditable saves)',
        'app/Services/IAM/UserPermissionOverrideService.php' => 'xlr8_iam_user_permission_denials',
        'app/Services/PersonUserTypeService.php' => 'xlr8_admin_person_user_types',
        'app/Services/Sales/Enquiry/EnquiryFollowupService.php' => 'xlr8_cre_enquiry_fup, xlr8_finexch_fup, xlr8_crm_enquiries_fup',
        'app/Services/Vehicle/Pricing/MasterImportLogService.php' => 'xlr8_pricing_master_imports',
        'app/Services/Vehicle/Pricing/PricingHistoryService.php' => 'xlr8_vehicle_pricing_history, xlr8_vehicle_pricing_addon_history, xlr8_vehicle_pricing_discount_history, xlr8_vehicle_pricing_accessory_history',
        'app/Services/Utils/ImportLogService.php' => 'import_logs',
        // D26 / DEC-095 #19: keeps each original encrypted, then masks KYC copies in history cells (comm thread extra_data,
        // audits) with base-query updates on purpose — no model events, so no new audit row copies the value again
        'app/Services/Platform/Privacy/KycHistoryMaskingService.php' => 'xlr8_privacy_kyc_mask_backup (+ masked history cells)',
        'app/Services/HR/EmployeeJourneyService.php' => 'xlr8_admin_employee_history',
        'app/Services/Utils/SynonymService.php' => 'xlr8_utils_synonyms',
        'app/Services/Vehicle/AccessoryExportService.php' => 'export_logs',
        'app/Services/Vehicle/Pricing/PricingHoldService.php' => 'xlr8_vehicle_pricing_holds',
        'app/Services/Vehicle/Pricing/Session/PricingSessionService.php' => 'xlr8_vehicle_pricing_import_sessions',
        // DEC-073: also undoes a discarded session's journalled rows exactly (raw restore, no events / validation)
        'app/Services/Vehicle/Pricing/Session/PricingChangeRecorder.php' => 'xlr8_vehicle_pricing_session_changes',
        // DEC-257: the pending pricing changes; also puts a discarded change's old values back exactly (raw restore)
        'app/Services/Vehicle/Pricing/Session/PendingChangeService.php' => 'xlr8_vehicle_pricing_pending_changes',
        'app/Services/Vehicle/Pricing/Engine/PricingCalculationService.php' => 'xlr8_vehicle_pricing_calc_results',
        'app/Services/Vehicle/Pricing/Engine/PricingRecalcService.php' => 'xlr8_vehicle_pricing_recalc_runs',
        'app/Services/Vehicle/Pricing/Engine/SnapshotPublisher.php' => 'xlr8_vehicle_pricing_snapshots',
    ];

    /**
     * Reviewed bulk maintenance tools (DEC-182, owner 18-10): operator-run, set-based rewrites / purges that keep their
     * query instead of saving row by row. path => why. A new one needs review.
     */
    private const BULK_TOOLS = [
        'app/Console/Commands/DataScopeBackfill.php' => 'fills empty scope codes on enquiries / bookings in bulk (DEC-071)',
        'app/Services/Vehicle/AccessoryService.php' => 'switches the accessory catalogue off before a workbook re-import (BUG-299: never deleted; items / scopes then saved through their services)',
        'app/Services/Vehicle/Pricing/PricingResetService.php' => 'local-only reset of the pricing tables',
        'app/Services/IAM/UserResetService.php' => 'the approved bulk purge of user accounts (W18j)',
        'app/Services/System/SystemResetService.php' => 'the system reset to a fresh state, superadmin only, after a backup (DEC-190)',
        'app/Services/Utils/KeyvalueMergeService.php' => 'moves the references of a duplicate key value to its main value, column by column, before KeyvalueService removes it (DEC-280)',
        'app/Services/Platform/Privacy/IdentifierRekeyService.php' => 're-encrypts copied Aadhaar / PAN with this server key, one column per update (DEC-218, U-5)',
    ];

    /**
     * Reviewed files whose matches are not table writes: path => why.
     */
    private const NOT_WRITES = [
        'app/Console/Commands/MaskKycHistory.php' => 'calls KycHistoryMaskingService::restore() (the masking engine), not a model restore',
    ];

    /** @var list<string> */
    private const PATTERNS = [
        '/\b[A-Z]\w*::(?:create|forceCreate|insert|insertGetId|insertOrIgnore|upsert|updateOrCreate|firstOrCreate|updateOrInsert|destroy|truncate)\(/',
        '/->(?:save|saveQuietly|forceDelete|restore)\(\s*\)/',
        '/->delete\(\s*\)/',
        '/->update(?:Quietly)?\(\s*(?:\[|\$\w+\s*\))/',
        '/->(?:insert|insertGetId|insertOrIgnore|upsert|increment|decrement|incrementEach|updateOrCreate|firstOrCreate|updateOrInsert)\(/',
        '/(?<!::class)\)->create\(/',
    ];

    public function test_no_file_adds_a_direct_write_beyond_the_legacy_baseline(): void
    {
        $root = dirname(__DIR__, 3);
        $baselineFile = __DIR__.'/direct-writes-baseline.json';
        /** @var array<string, int> $baseline */
        $baseline = is_file($baselineFile) ? (json_decode((string) file_get_contents($baselineFile), true) ?: []) : [];
        $found = $this->scan($root);

        if (getenv('UPDATE_DIRECT_WRITES_BASELINE') === '1') {
            $raised = array_filter($found, fn (int $n, string $f) => $n > ($baseline[$f] ?? 0), ARRAY_FILTER_USE_BOTH);   // an empty baseline means none allowed
            $this->assertSame([], $raised, 'The baseline never grows: write through the entity service instead (DEC-177).');
            ksort($found);
            file_put_contents($baselineFile, json_encode($found, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
            $this->addToAssertionCount(1);

            return;
        }

        $problems = [];
        foreach ($found as $file => $count) {
            $allowed = $baseline[$file] ?? 0;
            if ($count > $allowed) {
                $problems[] = "{$file}: {$count} direct writes (allowed {$allowed}) — write through the entity service (DEC-177)";
            }
        }
        foreach ($baseline as $file => $allowed) {
            if (($found[$file] ?? 0) < $allowed) {
                $problems[] = "{$file}: now ".($found[$file] ?? 0)." (baseline {$allowed}) — lower the baseline (see the class doc)";
            }
        }

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    /**
     * Traits that are part of the write path: every class using them extends an entity service (e.g. the TypedSlots /
     * OrgEntityConcerns / ExpiresActiveRows concerns).
     *
     * @return array<string, true> trait short name => true
     */
    private function serviceTraits(string $root): array
    {
        $users = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/app', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! str_ends_with((string) $file, '.php')) {
                continue;
            }
            $code = $this->withoutComments((string) file_get_contents((string) $file));
            if (! preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+\w+[^{]*\{(.*)$/ms', $code, $body)) {
                continue;
            }
            $isService = (bool) preg_match('/\bextends\s+\w*EntityService\b/', $code);
            preg_match_all('/^\s*use\s+([A-Z]\w*(?:\s*,\s*[A-Z]\w*)*)\s*[;{]/m', $body[1], $uses);
            foreach ($uses[1] as $list) {
                foreach (array_map('trim', explode(',', $list)) as $trait) {
                    $users[$trait][] = $isService;
                }
            }
        }

        return array_map(fn () => true, array_filter($users, fn (array $flags) => ! in_array(false, $flags, true)));
    }

    /** @return array<string, int> relative path (forward slashes) → number of direct writes */
    private function scan(string $root): array
    {
        $serviceTraits = $this->serviceTraits($root);
        $entityServices = $this->entityServices($root);
        $models = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/app/Models', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with((string) $file, '.php')) {
                $models[basename((string) $file, '.php')] = true;
            }
        }
        $found = [];
        foreach (self::ROOTS as $dir) {
            if (! is_dir($root.'/'.$dir)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if (! str_ends_with($path, '.php') || str_starts_with($path, 'app/Support/Entity/') || isset(self::SOLE_WRITERS[$path]) || isset(self::NOT_WRITES[$path]) || isset(self::BULK_TOOLS[$path])) {
                    continue;
                }
                $raw = (string) file_get_contents($file->getPathname());
                $code = $this->withoutComments($raw);
                if (preg_match('/\bextends\s+\w*EntityService\b/', $code)) {
                    continue;   // the write path itself
                }
                if (preg_match('/^\s*trait\s+(\w+)/m', $code, $trait) && isset($serviceTraits[$trait[1]])) {
                    continue;   // a trait only entity services use (part of the write path)
                }
                $code = $this->withoutServiceCalls($code, $entityServices, $raw);
                if (str_starts_with($path, 'app/Models/')) {
                    $code = $this->withoutModelEventHooks($code);
                }
                $count = 0;
                foreach (self::PATTERNS as $i => $pattern) {
                    if ($i === 0) {
                        // a static Model::create(...) counts only when the class is a model of this app (not Carbon::create,
                        // a Firebase message builder, …)
                        preg_match_all('/\b([A-Z]\w*)::(?:create|forceCreate|insert|insertGetId|insertOrIgnore|upsert|updateOrCreate|firstOrCreate|updateOrInsert|destroy|truncate)\(/', $code, $m);
                        $count += count(array_filter($m[1], fn (string $class) => isset($models[$class]) || in_array($class, ['self', 'static'], true)));

                        continue;
                    }
                    $count += preg_match_all($pattern, $code);
                }
                if ($count > 0) {
                    $found[$path] = $count;
                }
            }
        }

        return $found;
    }

    /**
     * Short names of the entity services (classes extending an EntityService, directly or through a base service).
     *
     * @return array<string, true>
     */
    private function entityServices(string $root): array
    {
        $parents = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/app', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with((string) $file, '.php') && preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+(\w+)\s+extends\s+\\\\?(?:\w+\\\\)*(\w+)/m', (string) file_get_contents((string) $file), $m)) {
                $parents[$m[1]] = $m[2];
            }
        }
        $services = ['EntityService' => true];
        do {
            $added = false;
            foreach ($parents as $class => $parent) {
                if (! isset($services[$class]) && isset($services[$parent])) {
                    $services[$class] = $added = true;
                }
            }
        } while ($added);

        return $services;
    }

    /**
     * Calls TO an entity service are the write path, not a direct write: `app(XService::class)->upsert(…)`, a promoted
     * or typed property `$this->contacts->upsert(…)`, a typed parameter `EntityService $service`, a variable
     *
     * `$svc = app(XService::class)` and a variable documented `/** @var EntityService *\/` (resolved at run time,
     * e.g. `app($serviceClass)`) are blanked out.
     *
     * @param  array<string, true>  $services
     */
    private function withoutServiceCalls(string $code, array $services, string $raw = ''): string
    {
        $isService = fn (string $class) => isset($services[$class]);
        $receivers = [];
        preg_match_all('/(?:private|protected|public|readonly)\s+(?:readonly\s+)?\??(\w+)\s+\$(\w+)/', $code, $props, PREG_SET_ORDER);
        foreach ($props as $p) {
            if ($isService($p[1])) {
                $receivers[] = '\$this->'.$p[2].'->';
            }
        }
        preg_match_all('/[(,]\s*\??(\w+)\s+(\$\w+)(?=\s*[,)=])/', $code, $params, PREG_SET_ORDER);
        preg_match_all('/@var\s+\\\\?(?:\w+\\\\)*(\w+)\s+(\$\w+)/', $raw, $docVars, PREG_SET_ORDER);
        foreach (array_merge($params, $docVars) as $p) {
            if ($isService($p[1])) {
                $receivers[] = preg_quote($p[2], '/').'->';
            }
        }
        preg_match_all('/(\$\w+)\s*=\s*app\(\s*\\\\?(?:\w+\\\\)*(\w+)::class\s*\)\s*;/', $code, $vars, PREG_SET_ORDER);
        foreach ($vars as $v) {
            if ($isService($v[2])) {
                $receivers[] = preg_quote($v[1], '/').'->';
            }
        }
        $code = (string) preg_replace_callback('/app\(\s*\\\\?(?:\w+\\\\)*(\w+)::class\s*\)->/', fn ($m) => $isService($m[1]) ? 'SERVICE::' : $m[0], $code);
        foreach ($receivers as $r) {
            $code = (string) preg_replace('/'.$r.'/', 'SERVICE::', $code);
        }

        return $code;
    }

    /**
     * A model's own lifecycle hooks (`static::deleting(fn …)` stamping `deleted_by`, a `saved` cascade of derived
     * columns) are part of that model's persistence, not a second write path: their bodies are blanked out.
     */
    private function withoutModelEventHooks(string $code): string
    {
        $events = 'creating|created|updating|updated|saving|saved|deleting|deleted|restoring|restored|forceDeleting|forceDeleted';
        while (preg_match('/\bstatic::(?:'.$events.')\(/', $code, $m, PREG_OFFSET_CAPTURE)) {
            $start = $m[0][1];
            $depth = 0;
            for ($i = $start + strlen($m[0][0]) - 1, $n = strlen($code); $i < $n; $i++) {
                $depth += $code[$i] === '(' ? 1 : ($code[$i] === ')' ? -1 : 0);
                if ($depth === 0) {
                    break;
                }
            }
            $code = substr($code, 0, $start).'MODEL_HOOK'.substr($code, $i + 1);
        }

        return $code;
    }

    /** Comments and doc blocks do not count (examples in PHPDoc, commented-out legacy code). */
    private function withoutComments(string $code): string
    {
        $out = '';
        foreach (token_get_all($code) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out .= is_array($token) ? $token[1] : $token;
        }

        return $out;
    }
}
