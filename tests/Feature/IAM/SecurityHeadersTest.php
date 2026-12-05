<?php

namespace Tests\Feature\IAM;

use App\Services\Platform\Settings\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** Go-live to-do S10: every response carries the baseline headers; the CSP mode follows the setting; violations are reported (DEC-111). */
class SecurityHeadersTest extends TestCase
{
    use DatabaseTransactions;

    /** DEC-216 / D-08: the policy is enforced by default. */
    public function test_baseline_headers_and_an_enforced_csp_by_default(): void
    {
        app(SettingsService::class)->reset('security.csp_mode');
        $this->get(route('backpack.auth.login'))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy')
            ->assertHeaderMissing('Content-Security-Policy-Report-Only');
        $this->getJson('/api/v1/vehicle/pricing/X')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_csp_names_its_report_endpoint(): void
    {
        app(SettingsService::class)->reset('security.csp_mode');
        $response = $this->get(route('backpack.auth.login'));

        $this->assertStringContainsString('report-uri '.route('csp.report'), (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('report-to csp', (string) $response->headers->get('Content-Security-Policy'));
        $response->assertHeader('Reporting-Endpoints', 'csp="'.route('csp.report').'"');
    }

    public function test_a_violation_report_is_logged_once_without_query_strings(): void
    {
        Cache::flush();
        Log::spy();
        $report = ['csp-report' => [
            'document-uri' => 'http://localhost/admin/sales/enquiry?mobile=9999999999',
            'effective-directive' => 'script-src-elem',
            'blocked-uri' => 'https://evil.example.com/x.js?token=abc',
        ]];

        // browsers send these without a CSRF token or session
        $this->call('POST', route('csp.report'), [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], json_encode($report))->assertNoContent();
        $this->call('POST', route('csp.report'), [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], json_encode($report))->assertNoContent();
        $this->call('POST', route('csp.report'), [], [], [], ['CONTENT_TYPE' => 'application/json'], 'not json')->assertNoContent();

        Log::shouldHaveReceived('warning')->once()->with('[CSP] violation', [
            'directive' => 'script-src-elem', 'blocked' => 'https://evil.example.com', 'page' => '/admin/sales/enquiry',
        ]);
    }

    public function test_the_csp_can_be_enforced_or_switched_off(): void
    {
        app(SettingsService::class)->set('security.csp_mode', 'enforce');
        $this->get(route('backpack.auth.login'))->assertHeader('Content-Security-Policy');
        app(SettingsService::class)->set('security.csp_mode', 'off');
        $this->get(route('backpack.auth.login'))->assertHeaderMissing('Content-Security-Policy')->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }
}
