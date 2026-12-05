<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\OrgService;
use App\Services\Sales\MenuCountService;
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

    /**
     * Status and query count of one GET as the superadmin. The menu badge counts (DEC-131, cached 60 s per data scope in
     * real use) are warmed first, so the budget measures the list, not a cold menu cache.
     */
    private function queriesFor(string $uri): int
    {
        $this->actingAs($this->admin(), 'backpack');
        app(MenuCountService::class)->counts();
        $count = 0;
        $this->app['events']->listen(QueryExecuted::class, function () use (&$count): void {
            $count++;
        });
        $this->get(backpack_url($uri))->assertOk();

        return $count;
    }

    public function test_the_person_list_reads_contacts_in_one_query_not_per_person(): void
    {
        $this->assertLessThan(self::QUERY_BUDGET, $this->queriesFor('org/person'), 'the person list was 850 queries with a per-row contact look-up');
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
        foreach (['vehicle/variant' => 'segment'] as $uri => $nameField) {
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

    /** Report A4: the variant grid sends its row actions once, as a template the page fills with each row's id. */
    public function test_the_variant_grid_sends_its_row_actions_once(): void
    {
        $this->actingAs($this->admin(), 'backpack');
        $html = (string) $this->get(backpack_url('vehicle/variant'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/const ACTION_TEMPLATE = ".*vehicle\\\\\/variant\\\\\/__ID__\\\\\/edit/', $html);
        if (! preg_match('/rowData:\s*(\[.*)$/m', $html, $m) || ! ($rows = json_decode(rtrim($m[1], " ,\r"), true))) {
            $this->markTestSkipped('vehicle/variant: no rows in xlrm_testing');
        }
        $this->assertArrayNotHasKey('action', $rows[0], 'no per-row action HTML');
        $this->assertStringNotContainsString('vehicle\/variant\/'.$rows[0]['id'].'\/edit', $html, 'no row carries its own edit link');
    }
}
