<?php

namespace Tests\Feature\IAM;

use App\Models\IAM\Module;
use App\Models\IAM\Process;
use App\Services\IAM\RbacService;
use Exception;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * IAM Modules / Processes screens (Q2): a module cannot be switched off while it has active processes, nor a process
 * while permissions still point at it; once nothing depends on them they can.
 */
class RbacServiceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_module_with_active_processes_cannot_be_deactivated(): void
    {
        $module = Module::create(['code' => 'QTMOD', 'name' => 'Q2 test module', 'is_active' => 1]);
        $process = Process::create(['module_code' => 'QTMOD', 'code' => 'QTPROC', 'name' => 'Q2 test process', 'is_active' => 1]);

        try {
            app(RbacService::class)->updateModule($module, ['is_active' => 0]);
            $this->fail('deactivating a module with an active process must throw');
        } catch (Exception $e) {
            $this->assertStringContainsString('active Process', $e->getMessage());
        }
        $this->assertSame(1, (int) $module->fresh()->getAttribute('is_active'));

        $process->update(['is_active' => 0]);
        $this->assertTrue(app(RbacService::class)->updateModule($module->fresh(), ['is_active' => 0]));
        $this->assertSame(0, (int) $module->fresh()->getAttribute('is_active'));
    }

    public function test_a_process_with_permissions_cannot_be_deactivated(): void
    {
        Module::create(['code' => 'QTMOD', 'name' => 'Q2 test module', 'is_active' => 1]);
        $process = Process::create(['module_code' => 'QTMOD', 'code' => 'QTPROC', 'name' => 'Q2 test process', 'is_active' => 1]);
        $permission = Permission::create(['name' => 'qtmod.qtproc.vw', 'guard_name' => 'web', 'module_code' => 'QTMOD', 'process_code' => 'QTPROC']);

        $this->expectExceptionMessage('Permission(s) exist');
        try {
            app(RbacService::class)->updateProcess($process, ['is_active' => 0]);
        } finally {
            $this->assertSame(1, (int) $process->fresh()->getAttribute('is_active'));
            $permission->delete();
        }
    }
}
