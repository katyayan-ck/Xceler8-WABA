<?php

namespace Tests\Feature\Sales;

use App\Models\Admin\Employee;
use App\Models\CRM\CreFollowup;
use App\Models\CRM\Enquiry;
use App\Models\CRM\EnquiryFollowup;
use App\Models\User;
use App\Services\OrgService;
use App\Services\Platform\Chat\ChatService;
use App\Services\Sales\Enquiry\EnquiryFilterService;
use App\Services\Sales\Enquiry\WhatsappEnquiryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * DEC-125 / DEC-128 (lite): WhatsappEnquiryService — create / update / assign / follow-ups / status for WhatsApp campaign
 * enquiries only (owner 10-10: contact number, lead date & time, campaign name and date required), and the
 * "WhatsApp Campaign Enquiries" listing.
 */
class WhatsappEnquiryServiceTest extends TestCase
{
    use DatabaseTransactions;

    private WhatsappEnquiryService $enquiries;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enquiries = app(WhatsappEnquiryService::class);
        $this->app['auth']->guard('backpack')->setUser(User::role('superadmin')->firstOrFail());
    }

    /** @return array<string, string> the four required fields (+ overrides) */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'mobile' => '9'.random_int(100000000, 999999999), 'lead_datetime' => '2026-10-10 11:30',
            'wapp_campaign_name' => 'ZQ Diwali PV', 'wapp_campaign_date' => '2026-10-08',
        ], $overrides);
    }

    private function employee(): Employee
    {
        return Employee::query()->where('employment_status', 'active')->whereNotNull('code')->first() ?? $this->markTestSkipped('no active employee');
    }

    private function otherEnquiry(): Enquiry
    {
        return Enquiry::withoutDataScope()->create(['enquiry_no' => 'EN-OTHER-'.uniqid(), 'mobile' => '6000000000', 'current_origin' => 'Xceler8', 'is_active' => 1]);
    }

    public function test_create_needs_the_four_fields_and_always_makes_a_whatsapp_enquiry(): void
    {
        $e = $this->enquiries->create($this->payload(['name' => 'Amit', 'wapp_campaign_segment' => 'PV', 'wapp_campaign_model' => 'THAR']));

        $this->assertSame(['WHATSAPP', 'WHATSAPP', 'WHATSAPP', 'DIGITAL'], [$e->origin, $e->current_origin, $e->source_code, $e->enquiry_type]);
        $this->assertSame('2026-10-10 11:30:00', (string) $e->refresh()->lead_datetime);
        $this->assertSame('2026-10-10', $e->enquiry_date?->toDateString(), 'the enquiry date is the lead date (a date cast)');
        $this->assertSame(['PV', 'THAR'], [$e->wapp_campaign_segment, $e->wapp_campaign_model]);

        try {
            $this->enquiries->create(['name' => 'Only a name']);
            $this->fail('the four fields are required');
        } catch (ValidationException $ex) {
            $this->assertEqualsCanonicalizing(['mobile', 'lead_datetime', 'wapp_campaign_name', 'wapp_campaign_date'], array_keys($ex->errors()));
        }
    }

    public function test_update_writes_only_the_given_fields_and_refuses_other_enquiries(): void
    {
        $e = $this->enquiries->create($this->payload());
        $this->enquiries->update($e, ['name' => 'Renamed', 'district' => 'BIKANER']);
        $e->refresh();
        $this->assertSame(['Renamed', 'BIKANER', 'ZQ Diwali PV'], [$e->name, $e->district, $e->wapp_campaign_name]);

        try {
            $this->enquiries->update($e, ['mobile' => '']);
            $this->fail('a required field cannot be blanked');
        } catch (ValidationException $ex) {
            $this->assertArrayHasKey('mobile', $ex->errors());
        }

        $this->expectException(ValidationException::class);
        $this->enquiries->update($this->otherEnquiry(), ['name' => 'x']);
    }

    public function test_assign_sets_each_role_and_refuses_unknown_people_roles_or_other_enquiries(): void
    {
        $e = $this->enquiries->create($this->payload());
        $emp = $this->employee();

        $this->enquiries->assign($e, 'fsc', $emp->code);
        $this->enquiries->assign($e, WhatsappEnquiryService::ROLE_CRE, $emp->code);
        $this->enquiries->assign($e, WhatsappEnquiryService::ROLE_CRM, $emp->code);
        $e->refresh();
        $this->assertSame([$emp->code, $emp->code, $emp->code], [$e->x8_sc_code, $e->assigned_cre_code, $e->assigned_crm_code]);

        $this->enquiries->assign($e, 'CRM', null);
        $this->assertNull($e->refresh()->assigned_crm_code);

        foreach ([[$e, 'FSC', 'NO-SUCH-EMP'], [$e, 'BOSS', $emp->code], [$this->otherEnquiry(), 'FSC', $emp->code]] as [$target, $role, $code]) {
            try {
                $this->enquiries->assign($target, $role, $code);
                $this->fail("{$role} / {$code} should be refused");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_fsc_and_crm_follow_ups_go_to_the_enquiry_table_and_cre_to_its_own(): void
    {
        $e = $this->enquiries->create($this->payload());
        $this->enquiries->assign($e, 'CRM', $this->employee()->code);

        $fsc = $this->enquiries->addFollowUp($e, 'FSC', ['remarks' => 'Called, wants a test drive', 'next_followup_date' => now()->addDays(2)->toDateString()]);
        $crm = $this->enquiries->addFollowUp($e, 'CRM', ['remarks' => 'Escalated']);
        $cre = $this->enquiries->addFollowUp($e, 'CRE', ['cre_customer_stage' => 'WARM', 'cre_fup_remarks' => 'Verified']);

        $this->assertInstanceOf(EnquiryFollowup::class, $fsc);
        $this->assertInstanceOf(EnquiryFollowup::class, $crm);
        $this->assertSame(['FSC', 'CRM'], [$fsc->fup_role, $crm->fup_role]);
        $this->assertInstanceOf(CreFollowup::class, $cre);
        $e->refresh();
        $this->assertSame([2, 1], [(int) $e->fup_count, (int) $e->cre_fup_count]);
        $this->assertSame('Called, wants a test drive', $e->first_fup_remarks);

        $this->expectException(ValidationException::class);
        $this->enquiries->addFollowUp($this->otherEnquiry(), 'FSC', ['remarks' => 'x']);
    }

    public function test_status_follows_the_stage_list_and_its_rules(): void
    {
        $e = $this->enquiries->create($this->payload());
        $reason = collect(OrgService::keywordValueByCode('LOST_REASON'))->pluck('code')->first() ?? $this->markTestSkipped('no LOST_REASON values');

        $this->enquiries->updateStatus($e, 'TEST_DRIVE');
        $this->assertSame('Test Drive', $e->refresh()->stage);

        foreach ([['Lost', []], ['Postponed', []], ['Lost', ['lost_reason' => 'NOT_A_REASON']], ['Nonsense', []]] as [$stage, $data]) {
            try {
                $this->enquiries->updateStatus($e, $stage, $data);
                $this->fail("{$stage} should be refused");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->enquiries->updateStatus($e, 'Lost', ['lost_reason' => $reason]);
        $this->enquiries->updateStatus($e, 'Postponed', ['next_followup_date' => now()->addWeek()->toDateString()]);
        $e->refresh();
        $this->assertSame('Postponed', $e->stage);
        $this->assertNull($e->lost_reason, 'reopening clears the lost fields');

        $this->expectException(ValidationException::class);
        $this->enquiries->updateStatus($this->otherEnquiry(), 'Lost', ['lost_reason' => $reason]);
    }

    public function test_the_listing_shows_whatsapp_enquiries_only_and_finds_them_by_reference(): void
    {
        $e = $this->enquiries->create($this->payload(['name' => 'ZQ List Customer']));
        $other = $this->otherEnquiry();

        $ids = array_column($this->enquiries->whatsappList(0, 500)['rows'], 'enquiry_id');
        $this->assertContains($e->id, $ids);
        $this->assertNotContains($other->id, $ids);
        $row = collect($this->enquiries->whatsappList(0, 500)['rows'])->firstWhere('enquiry_id', $e->id);
        // DEC-180: the customer name is stored in Title Case
        $this->assertSame(['ZQ Diwali PV', '2026-10-08', '2026-10-10 11:30', 'Zq List Customer'], [$row['campaign_name'], $row['campaign_date'], $row['lead_datetime'], $row['customer_name']]);
        $this->assertSame($e->id, $this->enquiries->find('XENQ-'.$e->id)?->id);

        // DEC-135: dev/admin keeps its own WhatsApp Campaign Enquiries list (EnquiryCrudController), not lite's grid
        $this->actingAs($this->superAdminUser(), 'backpack')->get(route('sales.enquiry.whatsapp-campaign'))->assertOk();
    }

    public function test_saved_filters_give_name_and_mobile_contacts_as_json(): void
    {
        foreach ([['ZQ One', '9811100001', 'ZQ-AUD-D1'], ['ZQ One Again', '9811100001', 'ZQ-AUD-D1'], ['ZQ Two', '9811100002', 'ZQ-AUD-D1'], ['ZQ Other', '9811100003', 'ZQ-AUD-D2']] as [$name, $mobile, $district]) {
            $this->enquiries->create($this->payload(['name' => $name, 'mobile' => $mobile, 'district' => $district]));
        }
        app(EnquiryFilterService::class)->create(['name' => 'ZQ audience', 'filters' => ['district' => ['ZQ-AUD-D1']], 'is_active' => true]);

        $this->assertContains('ZQ audience', array_column(json_decode($this->enquiries->savedFiltersJson(), true), 'name'));

        $contacts = json_decode($this->enquiries->contactsJsonForSavedFilter('ZQ audience'), true);
        $this->assertSame(2, $contacts['count'], 'one entry per mobile number');
        $this->assertEqualsCanonicalizing(['9811100001', '9811100002'], array_column($contacts['contacts'], 'mobile'));
        $this->assertSame(['name', 'mobile'], array_keys($contacts['contacts'][0]));
        $this->assertSame(3, $this->enquiries->audienceForSavedFilter('ZQ audience')['count'], 'the full audience keeps every enquiry');

        $nobody = User::create(['username' => 'wa_none_'.uniqid(), 'password' => bcrypt('x'), 'user_type' => 'Emp', 'is_active' => 1]);
        $this->expectException(AuthorizationException::class);
        $this->enquiries->contactsForSavedFilter('ZQ audience', as: $nobody);
    }

    public function test_create_campaign_enquiry_needs_only_campaign_id_mobile_and_name(): void
    {
        $e = $this->enquiries->createCampaignEnquiry('ZQ-CMP-118', '+91 98765-43210', 'ZQ Ravi Kumar', ['pincode' => '500101', 'campaign_model' => 'ZQ Model']);

        $this->assertSame(['9876543210', 'ZQ-CMP-118', 'ZQ-CMP-118', 'WHATSAPP', '500101', 'ZQ Model'], [
            $e->mobile, $e->wapp_campaign_id, $e->wapp_campaign_name, $e->current_origin, $e->zipcode, $e->wapp_campaign_model,
        ]);
        $this->assertStringContainsStringIgnoringCase('ravi', (string) $e->name);
        $this->assertNotNull($e->lead_datetime);
        $this->assertNotNull($e->wapp_campaign_date);
        $row = collect($this->enquiries->whatsappList(0, 500)['rows'])->firstWhere('enquiry_id', $e->id);
        $this->assertSame('ZQ-CMP-118', $row['campaign_id']);

        $named = $this->enquiries->createCampaignEnquiry('ZQ-CMP-119', '09876543211', 'ZQ Asha', ['campaign_name' => 'ZQ Festive', 'campaign_date' => '2026-11-01']);
        $this->assertSame(['9876543211', 'ZQ Festive'], [$named->mobile, $named->wapp_campaign_name]);
    }

    /** WhatsApp MOM point 4 (DEC-291 phase 2): one enquiry per customer number — a second reply reuses the first. */
    public function test_create_campaign_enquiry_reuses_the_numbers_existing_enquiry(): void
    {
        $first = $this->enquiries->createCampaignEnquiry('ZQ-CMP-201', '9876500301', 'ZQ First Reply');
        $again = $this->enquiries->createCampaignEnquiry('ZQ-CMP-202', '+91 98765 00301', 'ZQ Second Reply');

        $this->assertSame($first->id, $again->id, 'no duplicate for the same mobile');
        $this->assertSame('ZQ-CMP-201', $again->wapp_campaign_id, 'the existing enquiry is not overwritten');
        $this->assertTrue(collect(app(ChatService::class)->events($first))->contains('action', 'WHATSAPP_INBOUND'));
        $this->assertSame($first->id, $this->enquiries->existingForMobile('09876500301')?->id);

        $forced = $this->enquiries->createCampaignEnquiry('ZQ-CMP-203', '9876500301', 'ZQ Third', [], null, false);
        $this->assertNotSame($first->id, $forced->id, 'reuseExisting = false opens a new one');
    }

    public function test_create_campaign_enquiry_rejects_missing_required_values(): void
    {
        try {
            $this->enquiries->createCampaignEnquiry(' ', '12345', '');
            $this->fail('accepted blank values');
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(['wapp_campaign_id', 'mobile', 'name'], array_keys($e->errors()));
        }
    }

    private function superAdminUser(): User
    {
        return User::role('superadmin')->firstOrFail();
    }
}
