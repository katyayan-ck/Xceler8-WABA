<?php

namespace Tests\Feature\Sales;

use App\Models\CRM\Enquiry;
use App\Services\Sales\Enquiry\EnquiryListService;
use App\Services\Sales\Enquiry\EnquiryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\MakesSalesRecords;
use Tests\TestCase;

/**
 * DEC-171 slice 6 (owner 16-10): an enquiry is listed under its first origin **and** its current origin (Quick → Long in
 * both, Reference → Long in both, Xceler8 matched to the DMS dump stays in the Xceler8 list).
 */
class EnquiryOriginListsTest extends TestCase
{
    use DatabaseTransactions, MakesSalesRecords;

    public function test_an_enquiry_shows_in_the_lists_of_its_origin_and_its_current_origin(): void
    {
        $enquiry = $this->anEnquiry();
        $in = fn (string $scope) => Enquiry::query()->withoutGlobalScopes()->{$scope}()->whereKey($enquiry->id)->exists();

        $enquiry->forceFill(['origin' => 'REFERENCE', 'current_origin' => 'LONG'])->saveQuietly();
        $this->assertTrue($in('reference'));
        $this->assertTrue($in('long'));
        $this->assertFalse($in('quick'));

        $enquiry->forceFill(['origin' => 'Xceler8', 'current_origin' => 'LONG'])->saveQuietly();
        $this->assertTrue($in('xceler8'));
        $this->assertTrue($in('long'));
        $this->assertFalse($in('reference'));
    }

    /** BT-110: the Hyperlocal list keeps its "active only" filter for every hyperlocal condition (source or sub-source). */
    public function test_the_hyperlocal_list_shows_only_active_hyperlocal_enquiries(): void
    {
        $make = fn (array $fields): Enquiry => app(EnquiryService::class)->create($fields + ['mobile' => '9800000123']);
        $active = $make(['sub_source' => 'hyperlocal', 'is_active' => 1]);
        $lost = $make(['sub_source' => 'Hyperlocal', 'is_active' => 3]);
        $other = $make(['source_code' => 'WALKIN', 'is_active' => 1]);

        $ids = app(EnquiryListService::class)->getBaseQuery('hyperlocal')->withoutGlobalScopes()
            ->whereKey([$active->id, $lost->id, $other->id])->pluck('id')->all();

        $this->assertSame([$active->id], $ids);
    }

    /** DEC-361 (to-do 1.130): rows of the Xceler8 Fresh list carry a Call button to the phone dialer; other lists do not. */
    public function test_the_xceler8_fresh_list_rows_offer_a_call_button(): void
    {
        $list = app(EnquiryListService::class);
        $enquiry = app(EnquiryService::class)->create(['mobile' => '9800000124', 'origin' => 'Xceler8', 'current_origin' => 'Xceler8']);
        $lookups = $list->getEnquiryLookupMaps();

        $xceler8 = $list->mapData($enquiry, 0, $list->resolveMapType('xceler8'), $lookups + ['listType' => 'xceler8']);
        $master = $list->mapData($enquiry, 0, $list->resolveMapType('all'), $lookups + ['listType' => 'all']);

        $this->assertStringContainsString('href="tel:+919800000124"', $xceler8['action']);
        $this->assertStringNotContainsString('tel:', $master['action']);
    }
}
