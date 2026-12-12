<?php

namespace Tests\Feature\Waba;

use App\Models\Waba\WabaCampaign;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-368 (WhatsApp meeting 05-12, to-do 1.132): every new campaign carries its purpose (keyword WABA_CAMPAIGN_PURPOSE),
 * shown and filtered on the campaign list and the dashboard.
 */
class WabaCampaignPurposeTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->superadmin(), 'backpack');
        $this->fakeMeta();
    }

    public function test_the_owners_purposes_are_listed(): void
    {
        $this->assertSame(['NEW_ENQUIRY', 'FOLLOW_UP', 'SERVICE_REMINDER', 'INSURANCE_RENEWAL', 'OFFER_EVENT'], array_keys(WabaCampaign::purposes()));
        $this->assertSame('New Enquiry Generation', WabaCampaign::purposes()['NEW_ENQUIRY']);
    }

    public function test_a_new_campaign_needs_a_known_purpose_and_keeps_it(): void
    {
        $account = $this->account();
        $base = ['name' => 'ZQ Purpose', 'account_code' => $account->code, 'template_code' => $this->template($account)->code,
            'contact_source' => 'PASTE', 'contacts_text' => '9876500001, Amit'];

        $this->post(route('waba.campaigns.store'), $base)->assertSessionHasErrors('purpose_code');
        $this->post(route('waba.campaigns.store'), $base + ['purpose_code' => 'NOT_A_PURPOSE'])->assertSessionHasErrors('purpose_code');
        $this->assertSame(0, WabaCampaign::query()->where('name', 'ZQ Purpose')->count());

        $this->post(route('waba.campaigns.store'), $base + ['purpose_code' => 'SERVICE_REMINDER'])->assertRedirect();
        $campaign = WabaCampaign::query()->where('name', 'ZQ Purpose')->firstOrFail();
        $this->assertSame(['SERVICE_REMINDER', 'Service Reminder'], [$campaign->purpose_code, $campaign->purposeLabel()]);
        $this->get(route('waba.campaigns.show', $campaign->code))->assertOk()->assertSee('Service Reminder');
        $this->get(route('waba.campaigns.create'))->assertOk()->assertSee('name="purpose_code"', false)->assertSee('Insurance Renewal');
    }

    public function test_the_list_and_the_dashboard_filter_by_purpose(): void
    {
        $account = $this->account();
        $template = $this->template($account);
        $offer = $this->sentCampaign($account, $template, '9876500011, Amit', 'ZQ Offer run');
        $offer->forceFill(['purpose_code' => 'OFFER_EVENT'])->save();
        $this->sentCampaign($account, $template, '9876500012, Neha', 'ZQ Lead run');

        $this->get(route('waba.campaigns.index', ['purpose' => 'OFFER_EVENT']))->assertOk()
            ->assertSee('ZQ Offer run')->assertDontSee('ZQ Lead run')->assertSee('Offer / Event');
        $this->get(route('waba.dashboard.index', ['purpose' => 'NEW_ENQUIRY']))->assertOk()
            ->assertSee('ZQ Lead run')->assertDontSee('ZQ Offer run')->assertSee('New Enquiry Generation');
    }
}
