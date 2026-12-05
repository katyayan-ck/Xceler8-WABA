<?php

namespace Tests\Feature\Utils;

use App\Models\Admin\Branch;
use App\Services\Org\BranchService;
use App\Services\Utils\FormatAuditService;
use App\Services\Utils\KeywordMasterService;
use App\Support\Formats\CodeFormat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * DEC-217 B-14 (to-do 1.13): the code-format registry — every family's example fits it, an entity service refuses a
 * code that breaks its family, and the audit finds a stored code that breaks it.
 */
class CodeFormatRegistryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_every_family_example_fits_its_own_pattern(): void
    {
        foreach (CodeFormat::families() as $family) {
            $this->assertTrue(CodeFormat::matches($family, CodeFormat::example($family)), $family);
        }
        $this->assertFalse(CodeFormat::matches('permission', 'SLS_BKNG_CREATE'));
        $this->assertFalse(CodeFormat::matches('employee', 'EMP-12'));
    }

    public function test_a_code_that_breaks_its_family_is_refused_on_save(): void
    {
        $tag = strtoupper(substr(uniqid(), -3));

        try {
            app(KeywordMasterService::class)->create(['code' => "FMT-{$tag}", 'name' => 'Format check']);
            $this->fail('a hyphenated keyword master code was accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('code', $e->errors());
        }
        app(BranchService::class)->create(['code' => "FB{$tag}", 'name' => 'Format Branch', 'is_active' => true]);
        $this->assertTrue(Branch::query()->where('code', "FB{$tag}")->exists(), 'a code in the family is saved');
    }

    public function test_the_audit_reports_a_stored_code_that_breaks_its_family(): void
    {
        $tag = strtoupper(substr(uniqid(), -3));
        $branch = app(BranchService::class)->create(['code' => "FA{$tag}", 'name' => 'Audit Branch', 'is_active' => true]);
        Branch::query()->whereKey($branch->getKey())->toBase()->update(['code' => "FA {$tag}"]);   // as a legacy row would hold it

        $this->assertContains("FA {$tag}", app(FormatAuditService::class)->run()['branch']['bad']);
    }
}
