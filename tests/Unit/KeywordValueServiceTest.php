<?php

namespace Tests\Unit;

use App\Models\Utilities\KeyValue\Keyvalue;
use App\Models\Utilities\KeyValue\KeywordMaster;
use App\Services\KeywordValueService;
use App\Services\OrgService;
use App\Services\Utils\KeyvalueService;
use App\Services\Utils\KeywordMasterService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class KeywordValueServiceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_get_code_returns_code()
    {
        KeywordMaster::create(['code' => 'VTRANS', 'keyword' => 'Vehicle Transmission']);
        Keyvalue::create([
            'keyword_code' => 'VTRANS',
            'code' => 'AUTO',
            'value' => 'Automatic',
        ]);

        $this->assertEquals('AUTO', KeywordValueService::getCode('VTRANS', 'AUTO'));
    }

    public function test_get_enum_returns_array()
    {
        $result = KeywordValueService::getEnum('VTRANS');
        $this->assertIsArray($result);
    }

    public function test_uppercase_consistency()
    {
        // Self-contained test data
        KeywordMaster::create(['code' => 'VTRANS', 'keyword' => 'Vehicle Transmission']);
        Keyvalue::create([
            'keyword_code' => 'VTRANS',
            'code' => 'AUTO',
            'value' => 'Automatic',
        ]);

        $this->assertEquals('AUTO', KeywordValueService::getCode('vtrans', 'auto'));
    }

    /** DEC-207 F-02: active-only and all-values answers are cached apart; an edit makes the keyword's whole cache stale. */
    public function test_cached_lookups_follow_the_active_flag_and_every_edit(): void
    {
        $keyword = 'ZQKW'.strtoupper(substr(uniqid(), -5));
        app(KeywordMasterService::class)->create(['code' => $keyword, 'keyword' => "Zq {$keyword}"]);
        $values = app(KeyvalueService::class);
        $on = $values->create(['keyword_code' => $keyword, 'code' => 'ON', 'value' => 'On']);
        $values->create(['keyword_code' => $keyword, 'code' => 'OFF', 'value' => 'Off', 'is_active' => false]);
        Cache::put('zq_unrelated', 'kept', 60);

        $this->assertSame(['OFF', 'ON'], $this->sorted(array_keys(KeywordValueService::getEnum($keyword, false))), 'all values');
        $this->assertSame(['ON'], array_keys(KeywordValueService::getEnum($keyword)), 'active only — not the cached all-values list');
        $this->assertNotNull(KeywordValueService::getByCode($keyword, 'ON'));
        $this->assertSame(['ON'], OrgService::getKeyValuesByCode($keyword)->pluck('code')->all());

        $values->update($on, ['is_active' => false]);   // clears the keyword's cache

        $this->assertNull(KeywordValueService::getByCode($keyword, 'ON'), 'the single value is not served stale');
        $this->assertSame([], OrgService::getKeyValuesByCode($keyword)->pluck('code')->all(), 'F-03: the OrgService copy follows too');
        $this->assertSame([], KeywordValueService::getEnum($keyword));
        $this->assertSame('kept', Cache::get('zq_unrelated'), 'only look-ups are cleared, never the whole cache');
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function sorted(array $codes): array
    {
        sort($codes);

        return $codes;
    }
}
