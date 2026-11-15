<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Services\Sales\Enquiry\Demo\DemoEnquiryListService;
use App\Services\Sales\Enquiry\WhatsappEnquiryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Owner 16-11: Sales → Enquiry lists of the WABA edition (WhatsApp Campaign, Unassigned Quick, Unassigned Long) — the
 * main app's design on demo rows; pushed WhatsApp enquiries appear on top; search / filter / sort / view.
 */
class DemoEnquiryScreensTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::role('superadmin')->firstOrFail(), 'backpack');
    }

    public function test_the_three_lists_render_with_the_toolbar_and_menu(): void
    {
        foreach (['whatsapp-campaign' => 'WhatsApp Campaign Enquiries', 'unassigned-quick' => 'Unassigned Quick Enquiries', 'unassigned-long' => 'Unassigned Long Enquiries'] as $uri => $title) {
            $this->get(backpack_url('sales/enquiry/'.$uri))->assertOk()
                ->assertSee($title)->assertSee('Customise Headers')->assertSee('id="exportCsv"', false)->assertSee('Demo data');
        }
    }

    public function test_grid_data_pages_searches_filters_and_sorts_demo_rows(): void
    {
        $page = $this->postJson(route('sales.enquiry.grid-data'), ['list_type' => 'unassigned_quick', 'startRow' => 0, 'endRow' => 50])->assertOk()->json();
        $this->assertCount(50, $page['rows']);
        $this->assertGreaterThan(50, $page['lastRow']);
        $this->assertStringContainsString('js-waba-send', $page['rows'][0]['action']);
        $this->assertSame('', $page['rows'][0]['x8_sc_code'], 'unassigned rows have no SC');

        $name = $page['rows'][3]['name'];
        $found = $this->postJson(route('sales.enquiry.grid-data'), ['list_type' => 'unassigned_quick', 'searchText' => $name])->json('rows');
        $this->assertNotEmpty($found);
        $this->assertContains($name, array_column($found, 'name'));

        $filtered = $this->postJson(route('sales.enquiry.grid-data'), ['list_type' => 'unassigned_long', 'filterModel' => ['segment_name' => ['filterType' => 'text', 'type' => 'equals', 'filter' => 'EV']]])->json('rows');
        $this->assertSame(['EV'], array_values(array_unique(array_column($filtered, 'segment_name'))));

        $sorted = $this->postJson(route('sales.enquiry.grid-data'), ['list_type' => 'unassigned_long', 'sortModel' => [['colId' => 'name', 'sort' => 'asc']]])->json('rows');
        $names = array_column($sorted, 'name');
        $copy = $names;
        natcasesort($copy);
        $this->assertSame(array_values($copy), $names);

        $this->postJson(route('sales.enquiry.grid-data'), ['list_type' => 'master'])->assertNotFound();
    }

    public function test_pushed_whatsapp_enquiries_are_listed_first_and_open_in_the_view_page(): void
    {
        $e = app(WhatsappEnquiryService::class)->createCampaignEnquiry('ZQ-CMP-DEMO', '9876500001', 'ZQ Pushed Customer');

        $first = $this->postJson(route('sales.enquiry.grid-data'), ['list_type' => 'whatsapp', 'startRow' => 0, 'endRow' => 10])->json('rows.0');
        $this->assertSame(['live-'.$e->id, 'ZQ Pushed Customer', 'ZQ-CMP-DEMO'], [$first['key'], $first['name'], $first['campaign_id']]);

        $this->get(route('sales.enquiry.demo.view', ['key' => 'live-'.$e->id]))->assertOk()->assertSee('ZQ Pushed Customer')->assertSee('WhatsApp Campaign Details');
        $this->get(route('sales.enquiry.demo.view', ['key' => 'demo-900001']))->assertOk()->assertSee('Demo data');
        $this->get(route('sales.enquiry.demo.view', ['key' => 'demo-1']))->assertNotFound();
    }

    public function test_demo_mobiles_can_never_be_real_indian_numbers(): void
    {
        $rows = $this->postJson(route('sales.enquiry.grid-data'), ['list_type' => 'unassigned_long'])->json('rows');
        foreach ($rows as $r) {
            $this->assertMatchesRegularExpression('/^5\d{9}$/', $r['mobile']);
        }
        $this->assertSame(array_keys(DemoEnquiryListService::LISTS), array_keys(app(DemoEnquiryListService::class)->counts()));
    }
}
