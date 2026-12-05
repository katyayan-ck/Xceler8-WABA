<?php

namespace Tests\Feature\Sales;

use App\Models\CRM\Enquiry;
use App\Models\Module\Finance\BookingFinance;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesSalesRecords;
use Tests\TestCase;

/**
 * Enquiry → Finance save (BUG-257, DEC-150): the server applies the finance form's rules
 * (`EnquiryFinanceService::validate()`), and a valid save stores the same fields as before.
 */
class EnquiryFinanceSaveTest extends TestCase
{
    use DatabaseTransactions, MakesSalesRecords;

    private Enquiry $enquiry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail(), 'backpack');
        $this->enquiry = $this->anEnquiry();
    }

    /** @param  array<string, mixed>  $data */
    private function save(array $data): TestResponse
    {
        return $this->from('/admin/sales/enquiry/finance/'.$this->enquiry->id.'/edit')
            ->put(route('sales.enquiry.finance.update', $this->enquiry->id), $data);
    }

    public function test_finance_mode_and_case_status_are_required(): void
    {
        $this->save([])->assertSessionHasErrors(['fin_mode', 'case_status']);
    }

    public function test_in_house_finance_done_needs_the_instrument_loan_and_file_charge(): void
    {
        $this->save(['fin_mode' => 'IN_HOUSE', 'case_status' => 2, 'loan_status' => 'Complete', 'financier' => '1',
            'instrument_type' => 2])
            ->assertSessionHasErrors(['instrument_ref_no', 'loan_amount', 'file_charge']);
    }

    public function test_in_house_cannot_be_a_lost_case_nor_done_with_a_pending_loan(): void
    {
        $this->save(['fin_mode' => 'IN_HOUSE', 'case_status' => 3, 'loan_status' => 'Pending', 'financier' => '1'])
            ->assertSessionHasErrors(['case_status']);
        $this->save(['fin_mode' => 'IN_HOUSE', 'case_status' => 2, 'loan_status' => 'Pending', 'financier' => '1'])
            ->assertSessionHasErrors(['loan_status']);
    }

    public function test_a_complete_in_house_case_is_saved_as_done(): void
    {
        $this->save(['fin_mode' => 'IN_HOUSE', 'case_status' => 2, 'loan_status' => 'Complete', 'financier' => '1',
            'instrument_type' => 3, 'instrument_proof' => UploadedFile::fake()->create('proof.pdf', 10, 'application/pdf'),
            'loan_amount' => 500000, 'margin_money' => 20000, 'file_charge' => 5000])
            ->assertSessionHasNoErrors()->assertRedirect(backpack_url('sales/enquiry/finance/int-in-finance'));

        $enqNo = $this->enquiry->enquiry_no ?? $this->enquiry->oem_enquiry_no ?? 'XENQ-'.$this->enquiry->id;
        $finance = BookingFinance::where('enq_no', $enqNo)->firstOrFail();
        $this->assertSame(2, (int) $finance->status);
        $this->assertEquals(500000, $finance->loan_amount);
    }

    public function test_cash_needs_no_financier_and_stores_no_loan_fields(): void
    {
        $this->save(['fin_mode' => 'CASH', 'case_status' => 3, 'case_lost_reason' => '1', 'loan_amount' => 1000])
            ->assertSessionHasNoErrors()->assertRedirect(backpack_url('sales/enquiry/finance/not-interested'));

        $enqNo = $this->enquiry->enquiry_no ?? $this->enquiry->oem_enquiry_no ?? 'XENQ-'.$this->enquiry->id;
        $this->assertNull(BookingFinance::where('enq_no', $enqNo)->firstOrFail()->loan_amount);
    }

    public function test_other_modes_need_the_financier_and_loan_status(): void
    {
        $this->save(['fin_mode' => 'YET_TO_DECIDE', 'case_status' => 1])
            ->assertSessionHasErrors(['financier', 'loan_status']);
    }
}
