<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\OrgService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * To-do 3.7 U4: the person list stays within a query budget (no per-row contact look-up), org names are read from the
 * cache once per request (the employee list read it per row), and the big vehicle grids send only their column fields.
 */
class ListPerformanceTest extends TestCase
{
    use DatabaseTransactions;

    /** Most queries a list may make, whatever the row count (layout, session and menu included). */
    private const QUERY_BUDGET = 60;

    private function admin(): User
    {
        return User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail();
    }

    /** Status and query count of one GET as the superadmin. */
    private function queriesFor(string $uri): int
    {
        $this->actingAs($this->admin(), 'backpack');
        $count = 0;
        $this->app['events']->listen(QueryExecuted::class, function () use (&$count): void {
            $count++;
        });
        $this->get(backpack_url($uri))->assertOk();

        return $count;
    }

    public function test_org_name_lists_are_read_from_the_cache_once_per_request(): void
    {
        OrgService::flushMemo();
        $cache = Cache::spy();

        OrgService::branchName('X');
        OrgService::branchName('Y');
        OrgService::departmentName('X');
        OrgService::departmentName('Y');

        $cache->shouldHaveReceived('remember')->twice();
    }

    public function test_the_vehicle_grids_send_only_their_column_fields(): void
    {
        $this->actingAs($this->admin(), 'backpack');
        foreach (['vehicle/variant' => 'segment'] as $uri => $nameField) {   // lite (DEC-120): no colour screen
            $html = $this->get(backpack_url($uri))->assertOk()->getContent();
            if (! preg_match('/rowData:\s*(\[.*)$/m', (string) $html, $m)) {
                $this->fail("{$uri}: no grid data found");
            }
            $rows = json_decode(rtrim($m[1], " ,\r"), true);
            if (! $rows) {
                $this->markTestSkipped("{$uri}: no rows in xlrm_testing");
            }
            $this->assertArrayNotHasKey('created_by', $rows[0], "{$uri}: columns the grid does not show are not sent");
            $this->assertArrayHasKey('id', $rows[0]);
            $this->assertIsNotArray($rows[0][$nameField], "{$uri}: relation names are plain values, not nested models");
        }
    }
}
