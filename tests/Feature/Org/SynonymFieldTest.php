<?php

namespace Tests\Feature\Org;

use App\Services\Org\BranchService;
use App\Services\Org\LocationService;
use App\Services\Utils\SynonymService;
use App\Services\Vehicle\VehicleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * DEC-197 (owner 19-10): the regular entity services resolve a known spelling through the synonym service — here a
 * location saved with a branch's synonym stores the branch's code; an unknown spelling is still refused.
 */
class SynonymFieldTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        app(SynonymService::class)->forgetCache('Branch');   // the rows roll back; drop the cached map too
        parent::tearDown();
    }

    public function test_a_branch_synonym_is_saved_as_the_branch_code(): void
    {
        $tag = strtoupper(substr(uniqid(), -5));
        app(BranchService::class)->create(['code' => "SY{$tag}", 'name' => 'Synonym Branch', 'is_active' => true]);
        app(SynonymService::class)->setSynonym('Branch', "SY{$tag}", "Old Name {$tag}");

        $location = app(LocationService::class)->create(['code' => "SL{$tag}", 'name' => 'Synonym Site', 'branch_code' => "old name {$tag}", 'is_active' => true]);

        $this->assertSame("SY{$tag}", $location->branch_code);
        $this->expectException(ValidationException::class);
        app(LocationService::class)->create(['code' => "SM{$tag}", 'name' => 'Unknown Branch Site', 'branch_code' => "NOPE{$tag}", 'is_active' => true]);
    }

    /** DEC-197: keyword look-ups (fuel, permit) used by the vehicle services accept a known spelling too. */
    public function test_a_fuel_synonym_resolves_to_the_fuel_code(): void
    {
        $vehicles = app(VehicleService::class);
        $code = array_key_first($vehicles->keywordOptions('FUEL_TYPE'));
        if ($code === null) {
            $this->markTestSkipped('No fuel values in the test database.');
        }
        app(SynonymService::class)->setSynonym('Fuel', (string) $code, 'ZZ FUEL ALIAS');
        app(SynonymService::class)->forgetCache('Fuel');

        $this->assertSame((string) $code, $vehicles->keywordCode('FUEL_TYPE', 'zz fuel alias'));
        $this->assertNull($vehicles->keywordCode('FUEL_TYPE', 'ZZ NOT A FUEL'));
        app(SynonymService::class)->forgetCache('Fuel');
    }
}
