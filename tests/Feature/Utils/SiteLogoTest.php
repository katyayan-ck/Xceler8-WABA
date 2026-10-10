<?php

namespace Tests\Feature\Utils;

use App\Models\User;
use App\Services\Platform\Settings\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * DEC-083: the site logo is an image setting (branding.logo) uploaded in Settings; the admin header in both layouts
 * shows it and always links to the dashboard, the login page shows it; unset, the built-in images stay.
 */
class SiteLogoTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->user = User::create(['username' => 'logo_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        foreach (['utl.settings.vw', 'utl.settings.mg'] as $permission) {
            $this->user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        app(SettingsService::class)->reset('branding.logo');
    }

    public function test_the_login_page_shows_the_site_logo(): void
    {
        $this->get(backpack_url('login'))->assertOk()->assertSee('xl-site-logo', false)->assertSee(site_logo_url(), false);
    }
}
