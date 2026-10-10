<?php

namespace Tests\Unit\Services\IAM;

use App\Models\Admin\Location;
use App\Models\CRM\Enquiry;
use App\Models\Vehicle\Variant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-071: an enquiry fills its empty scope codes on save (a variant gives its model and segment; a location gives
 * its branch) without overwriting codes already set. Lite edition (DEC-120): bookings no longer exist.
 */
class ScopeCodeFillerTest extends TestCase
{
    use DatabaseTransactions;

    /** @param  array<string, mixed>  $attributes */
    private function enquiry(array $attributes): Enquiry
    {
        return Enquiry::withoutDataScope()->create($attributes + ['enquiry_no' => 'EN-FILL-'.uniqid(), 'mobile' => '6000000000']);
    }

    public function test_an_enquiry_takes_model_and_segment_from_its_variant(): void
    {
        $variant = Variant::query()->whereNotNull('model_code')->toBase()->first(['code', 'model_code', 'segment_code']);
        if (! $variant) {
            $this->markTestSkipped('Needs a vehicle variant in xlrm_testing.');
        }

        $enquiry = $this->enquiry(['variant_code' => $variant->code]);

        $this->assertSame(strtoupper($variant->model_code), strtoupper((string) $enquiry->getAttribute('model_code')));
        $this->assertSame(strtoupper($variant->segment_code), strtoupper((string) $enquiry->getAttribute('segment_code')));
    }

    public function test_a_location_gives_the_branch_and_set_codes_are_kept(): void
    {
        $location = Location::query()->whereNotNull('branch_code')->toBase()->first(['code', 'branch_code']);
        if (! $location) {
            $this->markTestSkipped('Needs a location in xlrm_testing.');
        }

        $enquiry = $this->enquiry(['dealer_location' => $location->code, 'segment_code' => 'KEEP']);

        $this->assertSame(strtoupper($location->branch_code), strtoupper((string) $enquiry->getAttribute('dealer_branch')));
        $this->assertSame('KEEP', $enquiry->getAttribute('segment_code'));
    }
}
