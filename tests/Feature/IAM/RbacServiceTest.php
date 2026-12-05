<?php

namespace Tests\Feature\IAM;

use App\Models\IAM\Module;
use App\Models\IAM\Permission;
use App\Models\IAM\Process;
use App\Services\IAM\Rbac\ModuleService;
use App\Services\IAM\Rbac\PermissionService;
use App\Services\IAM\Rbac\ProcessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * IAM Modules / Processes / Permissions (Q2, DEC-177): written only through their entity services. A module cannot be
 * switched off while it has active processes, nor a process while permissions still point at it; once nothing depends
 * on them they can. Codes and permission names are permanent; a permission name follows DEC-104 and the web guard.
 */
class RbacServiceTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array{0: Module, 1: Process} */
    private function moduleWithProcess(): array
    {
        $module = app(ModuleService::class)->create(['code' => 'QTMOD', 'name' => 'q2 test module', 'is_active' => 1]);
        $process = app(ProcessService::class)->create(['module_code' => 'QTMOD', 'code' => 'QTPROC', 'name' => 'q2 test process', 'is_active' => 1]);

        return [$module, $process];
    }

    public function test_a_module_with_active_processes_cannot_be_deactivated(): void
    {
        [$module, $process] = $this->moduleWithProcess();
        $this->assertSame('Q2 Test Module', $module->name, 'name in Title Case');

        try {
            app(ModuleService::class)->update($module, ['is_active' => 0]);
            $this->fail('deactivating a module with an active process must be refused');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('active process', implode(' ', $e->errors()['is_active']));
        }
        $this->assertTrue((bool) $module->fresh()->is_active);

        app(ProcessService::class)->update($process, ['is_active' => 0]);
        app(ModuleService::class)->update($module->fresh(), ['is_active' => 0]);
        $this->assertFalse((bool) $module->fresh()->is_active);
    }

    public function test_a_process_with_permissions_cannot_be_deactivated(): void
    {
        [, $process] = $this->moduleWithProcess();
        app(PermissionService::class)->create(['name' => 'qtmod.qtproc.vw', 'module_code' => 'QTMOD', 'process_code' => 'QTPROC']);

        $this->expectException(ValidationException::class);
        try {
            app(ProcessService::class)->update($process, ['is_active' => 0]);
        } finally {
            $this->assertTrue((bool) $process->fresh()->is_active);
        }
    }

    public function test_codes_and_permission_names_are_permanent_and_validated(): void
    {
        [$module] = $this->moduleWithProcess();
        app(ModuleService::class)->update($module, ['code' => 'RENAMED', 'name' => 'renamed']);
        $this->assertSame('QTMOD', $module->fresh()->code, 'the module code never changes');

        $permission = app(PermissionService::class)->create(['name' => 'qtmod.qtproc.cr', 'module_code' => 'QTMOD', 'process_code' => 'QTPROC']);
        $this->assertSame('web', $permission->guard_name);
        app(PermissionService::class)->update($permission, ['name' => 'qtmod.qtproc.zz', 'description' => 'Create things']);
        $this->assertSame(['qtmod.qtproc.cr', 'Create things'], [$permission->fresh()->name, $permission->fresh()->description]);

        foreach ([['name' => 'QTMOD_QTPROC_CR'], ['name' => 'qtmod.qtproc.ed', 'guard_name' => 'backpack']] as $bad) {
            try {
                app(PermissionService::class)->create($bad + ['module_code' => 'QTMOD', 'process_code' => 'QTPROC']);
                $this->fail(json_encode($bad).' was accepted');
            } catch (ValidationException) {
                $this->assertFalse(Permission::query()->where('name', $bad['name'])->exists());
            }
        }
    }
}
