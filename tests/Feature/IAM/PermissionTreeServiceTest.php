<?php

namespace Tests\Feature\IAM;

use App\Models\IAM\Permission;
use App\Services\IAM\PermissionTreeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The Module → Process → Permission tree behind the Designation permission panel (Q2). The panel saves the codes it
 * shows, so a permission missing from the tree would be revoked on the next save: every permission must appear once.
 */
class PermissionTreeServiceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_every_permission_appears_in_the_tree_exactly_once(): void
    {
        $tree = app(PermissionTreeService::class);

        $codes = $tree->flattenCodes($tree->buildTree());

        $this->assertEqualsCanonicalizing(Permission::query()->pluck('name')->all(), $codes);
        $this->assertSame(count($codes), count(array_unique($codes)));
    }

    public function test_names_are_grouped_by_module_and_process_with_legacy_last(): void
    {
        foreach (['sls.bkng.order_verify', 'fin.gen.im', 'branch.view'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $tree = collect(app(PermissionTreeService::class)->buildTree())->keyBy('code');
        $codesIn = fn (string $module, string $process) => collect($tree[$module]['processes'])->firstWhere('code', $process)['permissions'] ?? [];

        $this->assertContains('sls.bkng.order_verify', array_column($codesIn('SLS', 'BKNG'), 'code'), 'MODULE_PROCESS_ACTIVITY');
        $this->assertContains('fin.gen.im', array_column($codesIn('FIN', 'FIN_GEN'), 'code'), 'gen → the module\'s {MOD}_GEN process');
        $this->assertContains('branch.view', array_column($codesIn('LEGACY', 'OTHER'), 'code'), 'a name outside the format → LEGACY');
        $this->assertSame('LEGACY', $tree->keys()->last());
    }

    public function test_a_permission_saved_without_a_description_gets_the_default_and_the_tree_carries_it(): void
    {
        $blank = Permission::create(['name' => 'sls.bkng.qtdesc', 'guard_name' => 'web', 'module_code' => 'SLS', 'process_code' => 'BKNG']);
        $own = Permission::create(['name' => 'sls.bkng.qtown', 'guard_name' => 'web', 'module_code' => 'SLS', 'process_code' => 'BKNG', 'description' => 'Typed by an admin']);

        $this->assertSame('Qtdesc step in Booking (Sales).', $blank->refresh()->description);
        $this->assertSame('Typed by an admin', $own->refresh()->description, 'a typed description is kept');

        $tree = collect(app(PermissionTreeService::class)->buildTree())->keyBy('code');
        $booking = collect($tree['SLS']['processes'])->firstWhere('code', 'BKNG');
        $this->assertSame('Typed by an admin', collect($booking['permissions'])->firstWhere('code', 'sls.bkng.qtown')['description']);
        $this->assertArrayHasKey('description', $booking, 'process description for the hover text');
        $this->assertArrayHasKey('description', $tree['SLS'], 'module description for the hover text');
    }
}
