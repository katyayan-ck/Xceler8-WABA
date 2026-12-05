<?php

namespace Tests\Feature\Sales;

use App\Models\CRM\Campaign;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Sales campaigns write only through CampaignService (DEC-177): the screen's save formats the name and codes, every field
 * stays required, an unticked "forever" is saved as no, and a delete is soft (BaseModel stamps the actor).
 */
class CampaignServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail(), 'backpack');
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'zq  diwali mela', 'segment_code' => 'pv', 'model_code' => 'thar', 'activity_code' => 'mela',
            'start_date' => '2026-10-20', 'end_date' => '2026-10-25', 'branch_code' => 'bkn', 'location_code' => 'bkn01',
            'forever' => 1,
        ], $overrides);
    }

    public function test_the_screen_saves_formatted_values_and_an_unticked_forever_as_no(): void
    {
        $this->post(route('sales.campaign.store'), $this->payload())->assertRedirect(route('sales.campaign.index'))->assertSessionHasNoErrors();

        $campaign = Campaign::withoutGlobalScopes()->where('name', 'Zq Diwali Mela')->firstOrFail();
        $this->assertSame(['PV', 'THAR', 'MELA', 'BKN', 'BKN01'], [$campaign->segment_code, $campaign->model_code, $campaign->activity_code, $campaign->branch_code, $campaign->location_code]);
        $this->assertTrue((bool) $campaign->forever);

        $edit = $this->payload(['name' => 'zq diwali mela']);
        unset($edit['forever']);   // the checkbox is not sent when unticked
        $this->put(route('sales.campaign.update', $campaign->id), $edit)->assertSessionHasNoErrors();
        $this->assertFalse((bool) $campaign->fresh()->forever);
    }

    public function test_every_field_is_required(): void
    {
        $this->post(route('sales.campaign.store'), ['name' => 'Only a name'])
            ->assertSessionHasErrors(['segment_code', 'model_code', 'activity_code', 'start_date', 'end_date', 'branch_code', 'location_code']);
    }

    public function test_a_delete_is_soft(): void
    {
        $this->post(route('sales.campaign.store'), $this->payload(['name' => 'zq to delete']))->assertSessionHasNoErrors();
        $campaign = Campaign::withoutGlobalScopes()->where('name', 'Zq To Delete')->firstOrFail();

        $this->deleteJson(route('sales.campaign.destroy', $campaign->id))->assertOk()->assertJson(['success' => true]);

        $trashed = Campaign::withoutGlobalScopes()->withTrashed()->find($campaign->id);
        $this->assertNotNull($trashed->deleted_at);   // BaseModel stamps deleted_by with the web actor
    }
}
