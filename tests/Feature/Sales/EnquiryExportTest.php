<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\MakesSalesRecords;
use Tests\TestCase;

/**
 * The enquiry grids' CSV export (DEC-169 slice B1: its query, filters and row mapping live in `EnquiryListService`).
 * The download is streamed, so the content is read here — an error inside the stream would otherwise go unseen.
 */
class EnquiryExportTest extends TestCase
{
    use DatabaseTransactions, MakesSalesRecords;

    public function test_the_virtual_and_otf_lists_export_a_csv_with_a_header_and_rows(): void
    {
        $this->actingAs(User::role('superadmin')->firstOrFail(), 'backpack');
        $this->anEnquiry(['origin' => 'VIRTUAL']);   // DEC-220: the test copy has no enquiries of its own
        $this->anOtfBooking();

        foreach (['virtual', 'otf'] as $type) {
            $csv = $this->get("/admin/sales/enquiry/export?list_type={$type}")->assertOk()->streamedContent();
            $lines = array_values(array_filter(explode("\n", $csv)));

            $this->assertStringStartsWith('S.No.', ltrim($lines[0] ?? '', "\u{FEFF}\""), "{$type}: header row");
            $this->assertGreaterThan(1, count($lines), "{$type}: at least one data row");
        }
    }
}
