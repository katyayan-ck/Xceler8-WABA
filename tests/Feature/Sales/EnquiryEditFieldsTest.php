<?php

namespace Tests\Feature\Sales;

use App\Models\CRM\Enquiry;
use App\Models\User;
use App\Models\Vehicle\Variant;
use App\Services\OrgService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Testing-team findings 15-10-2026 on the enquiry form: Care Of is stored and shown again on edit.
 */
class EnquiryEditFieldsTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, string> */
    private function payload(array $overrides = []): array
    {
        $variant = Variant::withoutGlobalScopes()->from('xlr8_vehicle_variant as v')->toBase()->join('xlr8_vehicle_model as m', 'm.code', '=', 'v.model_code')
            ->whereNull('v.deleted_at')->whereNotNull('m.segment_code')
            ->first(['v.code', 'v.model_code', 'm.segment_code']) ?? $this->markTestSkipped('no active variant');

        return array_merge([
            'enquiry_type' => 'Retail', 'source_code' => 'WALKIN', 'name' => 'Care Of Test',
            'mobile' => '9'.random_int(100000000, 999999999), 'gender' => 'Male', 'zipcode' => '334001', 'tehsil' => 'Bikaner',
            'district' => 'Bikaner', 'city' => 'Bikaner', 'territory' => 'Urban', 'segment_code' => $variant->segment_code,
            'model_code' => $variant->model_code, 'variant_code' => $variant->code, 'purchase_type_crm' => 'First Time',
        ], $overrides);
    }

    public function test_care_of_is_saved_and_selected_again_on_edit(): void
    {
        $this->actingAs(User::role('superadmin')->firstOrFail(), 'backpack');
        $data = $this->payload(['care_of_type' => '2', 'care_of' => 'Ram Lal']);

        $this->post('/admin/sales/enquiry', $data)->assertSessionHasNoErrors();
        $enquiry = Enquiry::withoutGlobalScopes()->where('mobile', $data['mobile'])->latest('id')->firstOrFail();

        $this->assertSame('2', (string) $enquiry->care_of_type);
        $html = (string) $this->get("/admin/sales/enquiry/{$enquiry->id}/edit")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="2"\s+selected>\s*Daughter of/', $html);
    }

    /** BUG-285 / DEC-168: the edit page shows the first origin, the finance mode by name and the remark read-only. */
    public function test_the_edit_page_shows_the_origin_the_finance_mode_name_and_a_read_only_remark(): void
    {
        $this->actingAs(User::role('superadmin')->firstOrFail(), 'backpack');
        $data = $this->payload(['remarks' => 'First visit remark', 'fin_mode' => 'IN_HOUSE']);
        $this->post('/admin/sales/enquiry', $data)->assertSessionHasNoErrors();
        $enquiry = Enquiry::withoutGlobalScopes()->where('mobile', $data['mobile'])->latest('id')->firstOrFail();
        $enquiry->forceFill(['origin' => 'QUICK', 'current_origin' => 'LONG'])->saveQuietly();

        $html = (string) $this->get("/admin/sales/enquiry/{$enquiry->id}/edit")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="f-ro-enquiry-origin"[^>]*value="Dms Quick Enquiry"/', $html);
        $this->assertMatchesRegularExpression('/id="f-ro-finance-mode"[^>]*value="(Cash|Customer Self|In-house|Purchase Plan Cancelled|Yet To Decide)"/', $html, 'a name, not a code');
        $this->assertStringContainsString('First visit remark', $html);
        $this->assertStringNotContainsString('name="remarks"', $html, 'the remark cannot be edited');
    }

    /** DEC-171 (1.1): a new enquiry cannot start as "Purchase Plan Cancelled"; an existing one keeps showing it. */
    public function test_add_enquiry_does_not_offer_purchase_plan_cancelled(): void
    {
        $this->actingAs(User::role('superadmin')->firstOrFail(), 'backpack');

        $html = (string) $this->get('/admin/sales/enquiry/create')->assertOk()->getContent();

        $this->assertStringContainsString('value="IN_HOUSE"', $html);
        $this->assertStringNotContainsString('value="PURCHASE_PLAN_CANCELLED"', $html);
    }

    /**
     * DEC-171 (1.2 / 1.3): with no finance record the Case Status stays empty (it showed "In-Process"), and the X8 SC,
     * stored as an employee code, shows the consultant's name.
     */
    public function test_the_view_shows_no_invented_case_status_and_the_x8_sc_by_name(): void
    {
        $this->actingAs(User::role('superadmin')->firstOrFail(), 'backpack');
        $sc = collect(OrgService::getUsers(desigCode: OrgService::salesConsultantDesignations()))
            ->first(fn ($u) => filled($u['emp_code'] ?? null) && filled($u['display_name'] ?? null)) ?? $this->markTestSkipped('no sales consultant');
        $data = $this->payload(['fin_mode' => 'IN_HOUSE']);
        $this->post('/admin/sales/enquiry', $data)->assertSessionHasNoErrors();
        $enquiry = Enquiry::withoutGlobalScopes()->where('mobile', $data['mobile'])->latest('id')->firstOrFail();
        $enquiry->forceFill(['x8_sc_code' => $sc['emp_code']])->saveQuietly();

        $html = (string) $this->get("/admin/sales/enquiry/{$enquiry->id}/view")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="f-ro-case-status"[^>]*value=""/', $html);
        $this->assertStringContainsString('id="f-ro-x8-assigned-sc" type="text" class="form-control" value="'.e(OrgService::consultantLabel($sc['display_name'], $sc['mile_id'] ?? null, $sc['emp_code'])).'"', $html);   // DEC-322: Name - (Mile Id)
    }
}
