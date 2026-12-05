<?php

namespace App\Services\Utils;

use App\Models\Core\ImportLog;
use App\Models\User;
use App\Support\Import\ImportRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Reads the single `import_logs` table for the uniform import lists: one row per registered import (ImportRegistry)
 * with its responsible users and last run, and the last runs of one import for its History modal.
 */
class ImportListingService
{
    public const HISTORY_LIMIT = 10;

    /**
     * A queued / processing run older than this is treated as dead (worker killed, server restarted): the list stops
     * showing it as Running and a new run may start (03-11-2026). Above every import job's 30-minute timeout.
     */
    public const STALE_MINUTES = 60;

    /** @var array<int, string> user id => display name */
    private array $names = [];

    /**
     * Everything an imports page shows for one user (DEC-296: the Sales and Service pages share one view): the list rows
     * with whether the user may run each, and one progress entry per import — DEC-308: Google sheets too, shown in the
     * list's Progress column (its newest run, DEC-266).
     *
     *   app(ImportListingService::class)->page('service', backpack_user());
     *   // ['rows' => [[…, 'can_run' => true], …], 'progress' => ['oem_svc_workbook' => ['name' => 'Business Data', 'run' => …]]]
     *
     * @return array{rows: list<array<string, mixed>>, progress: array<string, array{name: string, run: ?array<string, mixed>}>}
     */
    public function page(string $area, User $user): array
    {
        $rows = array_map(fn (array $row) => $row + ['can_run' => $user->can($row['permission'])], $this->rows($area));
        $progress = [];
        foreach ($rows as $row) {
            $progress[$row['type']] = ['name' => $row['name'], 'run' => $this->progress($row['type'])];
        }

        return ['rows' => $rows, 'progress' => $progress];
    }

    /**
     * The list rows of one page.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $area): array
    {
        $imports = ImportRegistry::area($area);
        $latest = collect($imports)->keys()
            ->mapWithKeys(fn (string $type) => [$type => ImportLog::query()->where('import_type', $type)->latest('id')->first()]);
        $this->loadNames($latest->filter()->pluck('user_id'));

        $rows = [];
        foreach ($imports as $type => $import) {
            /** @var ImportLog|null $last */
            $last = $latest[$type];
            $rows[] = $import + [
                'type' => $type,
                'sheet_url' => ImportRegistry::sheetUrl($import),
                'responsible' => $this->responsible($import['permission']),
                'last_status' => $last?->status,
                'last_log_id' => $last?->id,
                'last_processed_on' => $last ? $this->processedAt($last) : null,
                'last_processed_by' => $last ? $this->name($last->user_id) : null,
                'running' => $last && $this->runIsLive($last),
            ];
        }

        return $rows;
    }

    /**
     * The last runs of one import (History modal): History ID, User Name, Status, Processed At.
     *
     * @return list<array<string, mixed>>
     */
    public function history(string $type, int $limit = self::HISTORY_LIMIT): array
    {
        $logs = ImportLog::query()->where('import_type', $type)->latest('id')->limit($limit)->get();
        $this->loadNames($logs->pluck('user_id'));

        return $logs->map(fn (ImportLog $log) => [
            'id' => $log->id,
            'user_name' => $this->name($log->user_id),
            'status' => $log->status,
            'processed_at' => $this->processedAt($log),
            'total' => (int) $log->total_records,
            'imported' => (int) $log->imported_count,
            'skipped' => (int) $log->skipped_count,
            'error_message' => $log->status === 'failed' ? $log->error_message : null,
            // DEC-266: the skipped rows with their reason, and the warnings (capped by the import that wrote them)
            'errors' => array_values(array_map('strval', array_filter((array) $log->errors, 'is_scalar'))),
            'warnings' => array_values(array_map('strval', array_filter((array) $log->warnings, 'is_scalar'))),
        ])->values()->all();
    }

    /**
     * The newest run of one import with its progress (the workbook progress bar); null = never run.
     *
     * @return array<string, mixed>|null
     */
    public function progress(string $type): ?array
    {
        $log = ImportLog::query()->where('import_type', $type)->latest('id')->first();
        if (! $log) {
            return null;
        }
        $this->loadNames(collect([$log->user_id]));
        $total = (int) $log->total_records;
        $done = (int) $log->processed_count;
        $finished = in_array($log->status, ['success', 'partial', 'failed'], true);

        return [
            'id' => $log->id,
            'file_name' => $log->filename,
            'user_name' => $this->name($log->user_id),
            'status' => $log->status,
            'finished' => $finished,
            'total_rows' => $total,
            'processed_rows' => $done,
            'percent' => $log->status === 'success' || $log->status === 'partial' ? 100
                : ($total > 0 ? min(100, round(($done / $total) * 100, 1)) : 0),
            'imported' => (int) $log->imported_count,
            'skipped' => (int) $log->skipped_count,
            'error_message' => $log->status === 'failed' ? $log->error_message : null,
            'processed_at' => $this->processedAt($log),
        ];
    }

    /** Whether a run of the import is going now (one flow for every import: the Play / upload is refused meanwhile). */
    public function isRunning(string $type): bool
    {
        $last = ImportLog::query()->where('import_type', $type)->latest('id')->first();

        return $last !== null && $this->runIsLive($last);
    }

    /** Queued / processing and not older than STALE_MINUTES. */
    private function runIsLive(ImportLog $log): bool
    {
        $since = $log->started_at ?? $log->created_at;

        return in_array($log->status, ['queued', 'processing'], true)
            && ($since === null || $since->gte(now()->subMinutes(self::STALE_MINUTES)));
    }

    /** Comma-separated names of the users holding a right (directly or through a role). */
    public function responsible(string $permission): string
    {
        try {
            return User::permission($permission)->get()
                ->map(fn (User $u) => (string) ($u->display_name ?: $u->name))
                ->filter()->unique()->sort()->implode(', ');
        } catch (\Throwable $e) {   // the right is not defined yet (Spatie PermissionDoesNotExist)
            Log::warning('Import list: responsible users not read', ['permission' => $permission, 'error' => $e->getMessage()]);

            return '';
        }
    }

    private function processedAt(ImportLog $log): ?string
    {
        return ($log->completed_at ?? $log->started_at ?? $log->created_at)?->toIso8601String();
    }

    private function loadNames(Collection $ids): void
    {
        $missing = $ids->filter()->unique()->diff(array_keys($this->names));
        if ($missing->isEmpty()) {
            return;
        }
        User::query()->whereKey($missing->all())->get()
            ->each(function (User $u) {
                $this->names[$u->id] = (string) ($u->display_name ?: $u->name);
            });
    }

    private function name(mixed $userId): string
    {
        return $userId ? ($this->names[(int) $userId] ?? '—') : 'System';
    }
}
