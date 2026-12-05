<?php

namespace Tests\Feature\Sales;

use App\Models\CRM\Lead;
use App\Models\CRM\LeadSource;
use App\Models\User;
use App\Models\Vehicle\Variant;
use App\Services\DateFormatService;
use App\Services\Sales\Lead\LeadService;
use App\Services\Sales\Lead\LeadSourceService;
use App\Services\Vehicle\ColorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * DEC-177 (to-do 1.61): leads and lead sources are written only through their entity services — the screens use them,
 * a lead is numbered past the user's data scope, its delivery date is read as ISO or the site format, its status is
 * required once it exists; a lead source's code is upper-case 3–10 characters and unique.
 */
class LeadServiceTest extends TestCase
{
    use DatabaseTransactions;

    private function as(string ...$permissions): static
    {
        $user = User::create(['username' => 'lead_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $user->givePermissionTo($permissions);
        $this->flushSession();
        $this->app['auth']->guard('backpack')->setUser($user->fresh());

        return $this;
    }

    /** @return array<string, string> a valid lead input */
    private function leadInput(): array
    {
        $variant = Variant::query()->whereNotNull('sub_segment_code')->whereRaw('CHAR_LENGTH(code) <= 20')->whereRaw('CHAR_LENGTH(model_code) <= 30')
            ->whereHas('vehicleModel')->first() ?? $this->markTestSkipped('no vehicle in this copy');
        // the colour master is empty in the copy: add one through its own service (DEC-177)
        $color = app(ColorService::class)->create(['segment_code' => $variant->segment_code, 'sub_segment_code' => $variant->sub_segment_code,
            'model_code' => $variant->model_code, 'variant_code' => $variant->code, 'code' => 'ZQ'.strtoupper(substr(uniqid(), -3)), 'name' => 'Test Red'])->code;
        $source = LeadSource::query()->value('code') ?? app(LeadSourceService::class)->create(['code' => 'ZQSRC', 'name' => 'Test'])->code;

        return ['source_code' => (string) $source, 'first_name' => 'asha', 'last_name' => 'rao', 'mobile' => '+91 98000 00001',
            'email' => 'Asha@Example.com', 'segment_code' => (string) $variant->segment_code, 'model_code' => (string) $variant->model_code,
            'variant_code' => (string) $variant->code, 'color_code' => (string) $color, 'priority' => 'high'];
    }

    public function test_the_screen_creates_a_numbered_lead_through_the_service(): void
    {
        $input = $this->leadInput();
        $this->as('sls.lead.cr')->post(route('sales.lead.store'), $input + ['expected_delivery_date' => '2026-12-01', 'lead_no' => 'HACK'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $lead = Lead::withoutDataScope()->latest('id')->firstOrFail();
        // numbered by the service (the last existing id + 1, as before), never from the form
        $this->assertMatchesRegularExpression('/^LD\d{6}$/', $lead->lead_no);
        $this->assertSame(1, Lead::withoutDataScope()->withTrashed()->where('lead_no', $lead->lead_no)->count(), 'the number is unique');
        $this->assertSame(['Asha', '9800000001', 'asha@example.com', '2026-12-01', now()->toDateString()],
            [$lead->first_name, $lead->mobile, $lead->email, $lead->expected_delivery_date->format('Y-m-d'), $lead->capture_date->format('Y-m-d')]);
    }

    public function test_an_edit_reads_the_site_date_format_and_needs_a_status(): void
    {
        $lead = app(LeadService::class)->create($this->leadInput());
        $siteDate = now()->addMonth()->format(app(DateFormatService::class)->phpFormat());

        app(LeadService::class)->update($lead, ['expected_delivery_date' => $siteDate, 'status' => 'in_followup']);
        $this->assertSame(now()->addMonth()->toDateString(), $lead->fresh()->expected_delivery_date->format('Y-m-d'));

        $this->expectException(ValidationException::class);
        app(LeadService::class)->update($lead, ['status' => '']);
    }

    public function test_lead_sources_are_validated_and_formatted(): void
    {
        $this->as('sls.ldsr.cr')->post(route('sales.lead-source.store'), ['code' => ' zqnew ', 'name' => 'Walk In Test', 'is_active' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue(LeadSource::query()->where('code', 'ZQNEW')->exists());
        $this->post(route('sales.lead-source.store'), ['code' => 'zqnew', 'name' => 'Again'])->assertSessionHasErrors('code');
        $this->post(route('sales.lead-source.store'), ['code' => 'ab', 'name' => 'Too short'])->assertSessionHasErrors('code');
    }
}
