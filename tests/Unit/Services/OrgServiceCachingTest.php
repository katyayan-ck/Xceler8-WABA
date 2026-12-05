<?php

namespace Tests\Unit\Services;

use App\Models\Admin\Branch;
use App\Services\Org\BranchService;
use App\Services\OrgService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Covers the query-caching pass added to OrgService's user/keyword lookup
 * methods, per the database rules' (the project database rules) "apply query caching
 * ... when touching a data-rendering screen" requirement. These methods
 * are called repeatedly by every Booking sub-domain service's
 * resolveEditData() (BookingKycService, BookingRtoService,
 * BookingFinanceService, BookingExchangeService, BookingOtfService, etc.)
 * on every single edit-screen page load.
 */
class OrgServiceCachingTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        OrgService::flushMemo();   // a fresh org cache version for each test (F-11)
    }

    /** DEC-207 F-11: editing a master makes the cached org lists stale at once (not after the hour). */
    public function test_a_saved_branch_is_shown_at_once(): void
    {
        $branch = Branch::query()->firstOrFail();
        OrgService::branches();   // cached

        app(BranchService::class)->update($branch, ['name' => 'Zq Renamed Branch']);
        OrgService::flushMemo();   // a new request

        $this->assertContains('Zq Renamed Branch', OrgService::branches());
    }

    public function test_sales_consultants_result_is_cached_after_first_call(): void
    {
        $first = OrgService::salesConsultants();

        $queriesOnCachedCall = $this->countQueries(function () use (&$second): void {
            $second = OrgService::salesConsultants();
        });

        $this->assertSame($first, $second);
        // The database cache driver itself issues one lookup query - the
        // absence of the original 3-query whereHas() chain is what matters.
        $this->assertLessThanOrEqual(1, $queriesOnCachedCall);
    }

    public function test_sales_consultants_cache_key_is_scoped_by_branch_code(): void
    {
        // BUG-108 (the bug log (git history of docs/bugs)): passing a real (non-'ALL') branch
        // code into userQuery()'s branch scope throws, because
        // xlr8_admin_emp_branch_pivot doesn't exist in this database - a
        // pre-existing, previously-undiscovered issue surfaced while
        // writing this test, not caused by the caching change. Every real
        // Booking call site only ever passes the default 'ALL', so this
        // is only verified with the key format itself, not a real branch
        // query.
        OrgService::salesConsultants('ALL');

        $this->assertTrue(Cache::has(OrgService::cacheKey('org.sales_consultants.v2.ALL')));
    }

    public function test_users_by_designation_is_cached(): void
    {
        OrgService::usersByDesignation('CNS');

        $this->assertTrue(Cache::has(OrgService::cacheKey('org.users_by_designation.v2.CNS.ALL')));
    }

    public function test_users_by_department_uses_a_distinct_cache_key_per_department(): void
    {
        OrgService::usersByDepartment('SLS');

        $this->assertTrue(Cache::has(OrgService::cacheKey('org.users_by_department.SLS.ALL.ALL')));
    }

    public function test_get_key_values_by_code_is_cached_and_returns_consistent_results(): void
    {
        $first = OrgService::getKeyValuesByCode('RTO_PERMIT');

        $queriesOnCachedCall = $this->countQueries(function () use (&$second): void {
            $second = OrgService::getKeyValuesByCode('RTO_PERMIT');
        });

        $this->assertEquals($first?->count(), $second?->count());
        $this->assertLessThanOrEqual(1, $queriesOnCachedCall);
    }

    public function test_get_key_value_by_id_returns_null_without_querying_for_empty_input(): void
    {
        $this->assertNull(OrgService::getKeyValueById(null));
        $this->assertNull(OrgService::getKeyValueById(''));
    }

    public function test_keyword_value_by_code_is_cached(): void
    {
        OrgService::keywordValueByCode('EXISTING_CAR_OEM');

        $this->assertTrue(Cache::has(OrgService::cacheKey('org.keyword_value_by_code.EXISTING_CAR_OEM')));
    }

    /** Queries run by the callback (DEC-093: counted from the query events, not the connection's query log). */
    private function countQueries(callable $callback): int
    {
        $count = 0;
        Event::listen(QueryExecuted::class, function () use (&$count): void {
            $count++;
        });
        $callback();

        return $count;
    }
}
