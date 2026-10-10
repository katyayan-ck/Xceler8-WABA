<?php

namespace Tests\Feature\IAM;

use App\Services\Platform\Settings\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The sign-in page shows the dealership's full (legal) name under the logo (owner 05-10), falling back to the short
 * name when the legal name is blank — both from Settings.
 */
class LoginPageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_full_dealership_name_is_under_the_logo(): void
    {
        app(SettingsService::class)->set('dealership.legal_name', 'Test Motors Private Limited');

        $this->get(route('backpack.auth.login'))->assertOk()->assertSee('Test Motors Private Limited');
    }

    public function test_the_short_name_is_used_when_the_legal_name_is_blank(): void
    {
        app(SettingsService::class)->set('dealership.legal_name', '');
        app(SettingsService::class)->set('dealership.name', 'Test Motors');

        $this->get(route('backpack.auth.login'))->assertOk()->assertSee('<div class="xl-auth-dealer h3 mt-2 mb-0">Test Motors</div>', false);
    }
}
