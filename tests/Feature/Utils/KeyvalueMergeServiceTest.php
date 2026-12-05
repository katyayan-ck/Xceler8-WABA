<?php

namespace Tests\Feature\Utils;

use App\Models\Utilities\KeyValue\Keyvalue;
use App\Models\Vehicle\Variant;
use App\Services\Utils\KeyvalueMergeService;
use App\Services\Utils\KeyvalueService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-280: identical key values (same value, case / spacing / punctuation ignored) merge into the value whose code has
 * no numeric suffix; the code references registered in config/keyvalue_references.php move first; a keyword whose
 * columns are not registered is only reported.
 */
class KeyvalueMergeServiceTest extends TestCase
{
    use DatabaseTransactions;

    private function value(string $keyword, string $code, string $value): Keyvalue
    {
        return app(KeyvalueService::class)->create(['keyword_code' => $keyword, 'code' => $code, 'value' => $value, 'level' => 0, 'status' => 1, 'is_active' => true]);
    }

    public function test_identical_values_merge_into_the_unsuffixed_code_and_references_move(): void
    {
        $keyword = 'BODY_TYPE';   // registered in config/keyvalue_references.php
        $main = $this->value($keyword, 'ZQ_PANEL', 'Zq Panel');
        $dup = $this->value($keyword, 'ZQ_PANEL_1', 'ZQ-PANEL');
        $other = $this->value($keyword, 'ZQ_PANEL_2', 'Zq Panel Van');   // a different value — never merged
        // the variant's legacy id column (the test copy holds no bookings / enquiries for the code columns)
        $variant = Variant::query()->first() ?? $this->markTestSkipped('No vehicle in this copy.');
        Variant::query()->whereKey($variant->id)->update(['body_type_id' => $dup->id]);

        $service = app(KeyvalueMergeService::class);
        $group = collect($service->plan([$keyword])['groups'])->first(fn ($g) => $g['main']['code'] === 'ZQ_PANEL');
        $this->assertNotNull($group);
        $this->assertSame(['ZQ_PANEL_1'], array_column($group['duplicates'], 'code'), 'only the identical value');
        $this->assertTrue($group['registered']);

        $result = $service->merge([$keyword]);

        $this->assertTrue($result->ok);
        $this->assertSoftDeleted('xlr8_utils_keyvalue', ['id' => $dup->id]);
        $this->assertNotSoftDeleted('xlr8_utils_keyvalue', ['id' => $main->id]);
        $this->assertNotSoftDeleted('xlr8_utils_keyvalue', ['id' => $other->id]);
        $this->assertSame($main->id, (int) Variant::query()->whereKey($variant->id)->value('body_type_id'), 'the reference moved');
    }

    public function test_a_keyword_without_registered_columns_is_only_reported(): void
    {
        // GENDER is a real keyword whose code columns are not registered in config/keyvalue_references.php
        $this->value('GENDER', 'ZQ_SAME', 'Zq Same');
        $dup = $this->value('GENDER', 'ZQ_SAME_1', 'ZQ SAME');

        $service = app(KeyvalueMergeService::class);
        $this->assertSame(['GENDER'], $service->plan(['GENDER'])['skipped']);
        $service->merge(['GENDER']);
        $this->assertNotSoftDeleted('xlr8_utils_keyvalue', ['id' => $dup->id]);
    }

    public function test_the_command_plans_by_default_and_merges_with_apply(): void
    {
        $this->value('SEGMENT', 'ZQSEG', 'Zq Seg');
        $dup = $this->value('SEGMENT', 'ZQSEG_1', 'ZQ SEG');

        $this->artisan('keyvalues:merge-duplicates', ['--keyword' => ['SEGMENT']])->assertSuccessful();
        $this->assertNotSoftDeleted('xlr8_utils_keyvalue', ['id' => $dup->id]);

        $this->artisan('keyvalues:merge-duplicates', ['--keyword' => ['SEGMENT'], '--apply' => true])->assertSuccessful();
        $this->assertSoftDeleted('xlr8_utils_keyvalue', ['id' => $dup->id]);
    }
}
