<?php

declare(strict_types=1);

namespace App\Services\System;

use App\Models\User;
use App\Services\IAM\AuditLogService;
use App\Services\Platform\Notify\BusinessNotifier;
use App\Services\Vehicle\Pricing\Import\VehicleInfoWorkbookService;
use App\Support\Result;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * System reset to a fresh state (DEC-190, owner 19-10): a reviewed bulk maintenance tool (DEC-182) — listed in the
 * write-path guard's BULK_TOOLS and the DB-facade guard's schema-tooling exemptions, because it empties every table of
 * the schema by name (most have no model).
 *
 * Order: preview → mandatory `pre-reset` backup → maintenance mode → purge → seed (SeedService, DEC-193) → caches
 * cleared → maintenance off → audit record. Uploaded files stay on disk (a restore needs them). Kept: the migrations table, the IAM catalogue (modules, processes,
 * permissions), the importers' configuration (user types, sheet headers, synonyms, the access map) and every superadmin
 * account with its role, role permissions, links, scopes and person record. Everything else is emptied.
 *
 *   $reset->preview();                                // [table => ['rows' => n, 'action' => 'keep'|'purge'|'partial']]
 *   $reset->run('RESET xlrm', seed: true, say: fn ($line) => …);   // Result ok {backup, purged, seed} | fail CONFIRM / BACKUP / FAILED
 */
final class SystemResetService
{
    /** Tables kept whole. */
    public const KEEP = [
        'migrations', 'xlr8_iam_module', 'xlr8_iam_process', 'xlr8_iam_permissions', 'xlr8_iam_user_type',
        'xlr8_vehicle_pricing_sheet_headers', 'xlr8_utils_synonyms', 'xlr8_iam_access_rule',
        // DEC-201 (owner 20-10): configuration lists no source workbook carries
        'xlr8_approval_topic', 'xlr8_comm_template', 'xlr8_comm_template_version', 'xlr8_crm_lead_sources', 'xlr8_crm_campaigns',
        'xlr8_booking_financier', 'xlr8_booking_insurer', 'xlr8_booking_dsa_master', 'xlr8_booking_rto_rule',
        'xlr8_utils_enum_columns', 'xlr8_utils_ticket_counter',
        // DEC-203: the permit map (the Rules sheet in the system's form) — without it taxi prices cannot publish
        'xlr8_vehicle_pricing_permit_map',
    ];

    /** Inject the backup and audit services (the seed service is resolved only when a reset runs). */
    public function __construct(
        private readonly BackupService $backups,
        private readonly AuditLogService $audit,
    ) {}

    /** The phrase the operator types to confirm (names the database being reset). */
    /**
     * DEC-216 / D-13: whether the House-keeping reset card may run here — null when it may, else the reason. The
     * production site is refused always; elsewhere the `seed.reset_screen` switch decides (the command line keeps working).
     */
    public function screenBlockedReason(): ?string
    {
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($host !== '' && in_array($host, array_map('strtolower', (array) config('seed.production_hosts', [])), true)) {
            return __('system.reset.production');
        }

        if (! class_exists(SeedService::class) || ! class_exists(VehicleInfoWorkbookService::class)) {
            return __('system.reset.disabled');   // DEC-355: the WABA edition carries no seeding (pricing workbooks)
        }

        return config('seed.reset_screen') ? null : __('system.reset.disabled');
    }

    /** The phrase the operator types to confirm a reset: "RESET <database name>". */
    public function phrase(): string
    {
        return 'RESET '.config('database.connections.mysql.database');
    }

    /**
     * Every table of the schema with its row count and what the reset does to it.
     *
     * @return array<string, array{rows: int, action: string}>
     */
    public function preview(): array
    {
        $partial = $this->partialRules();
        $out = [];
        foreach ($this->tables() as $table) {
            $out[$table] = [
                'rows' => (int) DB::table($table)->count(),
                'action' => in_array($table, self::KEEP, true) ? 'keep' : (isset($partial[$table]) ? 'partial' : 'purge'),
            ];
        }

        return $out;
    }

    /**
     * Reset and (by default) seed. Stops before touching anything when the phrase is wrong or the backup fails.
     *
     * @param  (callable(string): void)|null  $say
     */
    public function run(string $confirm, bool $seed = true, ?callable $say = null, ?string $source = null): Result
    {
        if (trim($confirm) !== $this->phrase()) {
            return Result::fail('CONFIRM', 'Type "'.$this->phrase().'" to confirm the reset.');
        }
        $actor = $this->superadmins()->first();
        @set_time_limit(0);

        $say && $say('Backing up (pre-reset)…');
        $backup = $this->backups->run('pre-reset', $actor);
        if (! $backup->ok) {
            return Result::fail('BACKUP', 'Reset stopped — the backup failed: '.$backup->message);
        }

        Artisan::call('down', ['--retry' => 60]);
        try {
            $say && $say('Purging…');
            $purged = $this->purge();
            $report = [];
            if ($seed) {
                $say && $say('Seeding…');
                $report = app(SeedService::class)->run(   // resolved when a reset runs: the WABA edition has no seeding (DEC-355)
                    [], $source, null, $say, $actor?->getKey());
            }
        } catch (Throwable $e) {
            return Result::fail('FAILED', 'The reset failed: '.$e->getMessage().' — restore '.$backup->data['id'].' to go back.');
        } finally {
            Artisan::call('optimize:clear');
            Artisan::call('permission:cache-reset');
            Artisan::call('up');
        }

        if ($actor) {
            $this->audit->record('system_reset', $actor, $actor, ['backup' => $backup->data['id'], 'tables' => count($purged),
                'seed' => array_map(fn ($r) => ['ok' => $r['ok'], 'counts' => $r['counts']], $report)], 'system');
        }

        app(BusinessNotifier::class)->system('reset', 'by user #'.(auth(backpack_guard_name())->id() ?? 'console').', backup '.$backup->data['id']);   // DEC-214 Y2

        return Result::ok(['backup' => $backup->data['id'], 'purged' => $purged, 'seed' => $report],
            'Reset done. The data before it is in backup '.$backup->data['id'].'.');
    }

    /**
     * Empty every table except the kept ones; partial tables keep only the superadmin rows.
     *
     * @return array<string, int> table => rows removed
     */
    private function purge(): array
    {
        $partial = $this->partialRules();
        // uploaded files stay on disk (the backup holds only the database, so a restore must find them); new media ids
        // continue after the old ones, so a new upload never lands in an old upload's folder
        $nextMedia = Schema::hasTable('media') ? (int) DB::table('media')->max('id') + 1 : null;
        $removed = [];
        Schema::disableForeignKeyConstraints();
        try {
            foreach ($this->tables() as $table) {
                if (in_array($table, self::KEEP, true)) {
                    continue;
                }
                $before = (int) DB::table($table)->count();
                if (isset($partial[$table])) {
                    [$column, $keep] = $partial[$table];
                    $query = DB::table($table);
                    $keep === [] ? $query->delete() : $query->where(fn ($q) => $q->whereNotIn($column, $keep)->orWhereNull($column))->delete();
                } else {
                    DB::table($table)->truncate();
                }
                $removed[$table] = $before - (int) DB::table($table)->count();
            }
            if ($nextMedia !== null) {
                DB::statement('ALTER TABLE `media` AUTO_INCREMENT = '.$nextMedia);
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return $removed;
    }

    /**
     * Tables that keep the superadmin rows: table => [column, kept values].
     *
     * @return array<string, array{0: string, 1: list<int|string>}>
     */
    private function partialRules(): array
    {
        $users = $this->superadmins();
        $ids = $users->pluck('id')->map(fn ($id) => (int) $id)->all();
        $persons = $users->pluck('person_code')->filter()->values()->all();
        $roles = DB::table(config('permission.table_names.roles'))->where('name', 'superadmin')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $rules = [
            'users' => ['id', $ids],
            config('permission.table_names.roles') => ['id', $roles],
            config('permission.table_names.model_has_roles') => ['model_id', $ids],
            config('permission.table_names.role_has_permissions') => ['role_id', $roles],
            config('permission.table_names.model_has_permissions') => ['model_id', $ids],
            'xlr8_admin_user_scopes' => ['user_id', $ids],
        ];
        foreach (['xlr8_admin_person', 'xlr8_admin_person_addresses', 'xlr8_admin_person_banking_details', 'xlr8_admin_person_contacts', 'xlr8_admin_person_user_types', 'xlr8_admin_employee', 'xlr8_admin_employee_history'] as $table) {
            $rules[$table] = ['person_code', $persons];
        }

        return array_filter($rules, fn ($rule, $table) => Schema::hasTable($table), ARRAY_FILTER_USE_BOTH);
    }

    /** @return Collection<int, User> */
    private function superadmins(): Collection
    {
        return User::query()->whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->orderBy('id')->get();
    }

    /** @return list<string> the schema's base tables */
    private function tables(): array
    {
        $database = (string) config('database.connections.mysql.database');

        return collect(Schema::getTables())
            ->filter(fn (array $t) => $t['schema'] === $database)   // getTables() lists every database on the server; views are not included
            ->pluck('name')->sort()->values()->all();
    }
}
