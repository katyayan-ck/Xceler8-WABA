<?php

namespace App\Services\IAM;

use App\Models\IAM\Module;
use App\Models\IAM\Permission;
use App\Models\IAM\Process;
use App\Services\IAM\Rbac\ModuleService;
use App\Services\IAM\Rbac\PermissionService;
use App\Services\IAM\Rbac\ProcessService;
use Illuminate\Support\Facades\DB;

/**
 * The permission catalogue (DEC-104): every module → process → permission with its description, as the rows of the
 * Permissions screen's .xlsx export, and the import that writes edited descriptions back. Only descriptions change on
 * import — codes and names are never created, renamed or removed from the workbook (that stays on the screens /
 * migrations), and a blank cell keeps the stored text.
 *
 *   $rows = app(PermissionCatalogueService::class)->rows();              // list of HEADINGS-shaped rows
 *   $summary = app(PermissionCatalogueService::class)->applyDescriptions($rows);   // ['modules' => 1, ...]
 */
class PermissionCatalogueService
{
    /** Column headings of the catalogue sheet (the import reads them as snake_case keys). */
    public const HEADINGS = ['Module Code', 'Module', 'Module Description', 'Process Code', 'Process', 'Process Description', 'Permission', 'Permission Description'];

    public const SHEET = 'Permissions';

    /**
     * One row per permission, ordered module → process → permission.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string, 7: string}>
     */
    public function rows(): array
    {
        $modules = Module::query()->get(['code', 'name', 'description'])->keyBy('code');
        $processes = Process::query()->get(['module_code', 'code', 'name', 'description'])->keyBy(fn (Process $p) => $p->module_code.'|'.$p->code);

        return Permission::query()->orderBy('module_code')->orderBy('process_code')->orderBy('name')
            ->get(['name', 'module_code', 'process_code', 'description'])
            ->map(function (Permission $p) use ($modules, $processes): array {
                $module = $modules[$p->module_code] ?? null;
                $process = $processes[$p->module_code.'|'.$p->process_code] ?? null;

                return [
                    (string) $p->module_code, (string) ($module->name ?? ''), (string) ($module->description ?? ''),
                    (string) $p->process_code, (string) ($process->name ?? ''), (string) ($process->description ?? ''),
                    (string) $p->name, (string) $p->description,
                ];
            })->values()->all();
    }

    /**
     * Write the descriptions of an imported catalogue. Rows are keyed by snake_case headings (`module_code`,
     * `module_description`, `process_code`, `process_description`, `permission`, `permission_description`); unknown
     * codes are counted as skipped, blank descriptions keep the stored text, unchanged ones are not written.
     *
     * @param  iterable<array<string, mixed>>  $rows
     * @return array{modules: int, processes: int, permissions: int, skipped: int}
     */
    public function applyDescriptions(iterable $rows): array
    {
        $summary = ['modules' => 0, 'processes' => 0, 'permissions' => 0, 'skipped' => 0];
        $seen = [];

        DB::transaction(function () use ($rows, &$summary, &$seen) {
            foreach ($rows as $row) {
                $moduleCode = strtoupper(trim((string) ($row['module_code'] ?? '')));
                $processCode = strtoupper(trim((string) ($row['process_code'] ?? '')));
                $name = trim((string) ($row['permission'] ?? ''));

                if ($moduleCode !== '' && ! isset($seen['m|'.$moduleCode])) {
                    $seen['m|'.$moduleCode] = true;
                    $summary['modules'] += $this->describe(Module::query()->where('code', $moduleCode)->first(), $row['module_description'] ?? null, $summary);
                }
                if ($processCode !== '' && ! isset($seen['p|'.$moduleCode.'|'.$processCode])) {
                    $seen['p|'.$moduleCode.'|'.$processCode] = true;
                    $summary['processes'] += $this->describe(Process::query()->where('module_code', $moduleCode)->where('code', $processCode)->first(), $row['process_description'] ?? null, $summary);
                }
                if ($name !== '') {
                    $summary['permissions'] += $this->describe(Permission::query()->where('name', $name)->first(), $row['permission_description'] ?? null, $summary);
                }
            }
        });

        return $summary;
    }

    /**
     * Set one record's description; 1 when it changed, 0 otherwise (a missing record counts as skipped).
     *
     * @param  array{modules: int, processes: int, permissions: int, skipped: int}  $summary
     */
    private function describe(Module|Process|Permission|null $model, mixed $text, array &$summary): int
    {
        $text = trim((string) $text);
        if ($model === null) {
            $summary['skipped']++;

            return 0;
        }
        if ($text === '' || $text === (string) $model->description) {
            return 0;
        }
        // DEC-177: through the entity service of the record (module / process: TEXT; permission: 500)
        $service = match (true) {
            $model instanceof Permission => app(PermissionService::class),
            $model instanceof Module => app(ModuleService::class),
            default => app(ProcessService::class),
        };
        $service->update($model, ['description' => $model instanceof Permission ? mb_substr($text, 0, 500) : $text]);

        return 1;
    }
}
