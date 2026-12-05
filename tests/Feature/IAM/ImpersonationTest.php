<?php

namespace Tests\Feature\IAM;

use App\Http\Middleware\ApplyImpersonation;
use App\Models\BaseModel;
use App\Models\User;
use App\Models\Utilities\Noty\Notification;
use App\Services\IAM\ImpersonationService;
use App\Services\IAM\SessionGuardService;
use App\Services\Platform\Help\HelpService;
use App\Services\Platform\Settings\SettingsService;
use App\Support\Audit\UserResolver;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use OwenIt\Auditing\Models\Audit;
use ReflectionMethod;
use Tests\TestCase;

/**
 * DEC-117 "Login As": only a superadmin may switch, never to themself / another superadmin / an inactive user; while
 * switched the request runs with the target's access (no bypass), writes and audits name the real superadmin, the
 * target is notified, start / end are audited, the switch expires, can be switched off, ends on sign-out, and the
 * target's own account actions are blocked.
 */
class ImpersonationTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        return User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->where('is_active', 1)->firstOrFail();
    }

    /** An active, unlocked, non-superadmin user without the audit-log permission (so access visibly changes). */
    private function target(): User
    {
        $user = User::query()->where('is_active', 1)->whereHas('roles')->whereDoesntHave('roles', fn ($q) => $q->where('name', 'superadmin'))
            ->orderBy('id')->get()->first(fn (User $u) => ! $u->can('sys.audt.vw'));

        return $user ?? $this->markTestSkipped('Needs an active non-superadmin user without sys.audt.vw.');
    }

    private function service(): ImpersonationService
    {
        return app(ImpersonationService::class);
    }

    /** @return array<string, array<string, mixed>> */
    private function switchedSession(User $admin, User $target, ?string $startedAt = null): array
    {
        return [ImpersonationService::SESSION_KEY => [
            'target_id' => $target->id, 'by_id' => $admin->id, 'reason' => 'checking access',
            'started_at' => $startedAt ?? now()->toIso8601String(), 'return_url' => null,
        ]];
    }

    public function test_a_superadmin_switches_and_the_target_is_notified_and_audited(): void
    {
        $admin = $this->admin();
        $target = $this->target();

        $this->actingAs($admin, 'backpack')
            ->post(route('iam.impersonation.start', $target->id), ['reason' => 'checking branch scope'])
            ->assertRedirect(backpack_url('dashboard'))
            ->assertSessionHas(ImpersonationService::SESSION_KEY.'.target_id', $target->id);

        $this->assertTrue(Audit::query()->where('event', ImpersonationService::EVENT_STARTED)
            ->where('user_id', $admin->id)->where('auditable_id', $target->id)->exists());
        $this->assertTrue(Notification::query()->where('user_id', $target->id)->where('description', 'like', '%checking branch scope%')->exists());
    }

    public function test_only_valid_switches_are_allowed(): void
    {
        $admin = $this->admin();
        $target = $this->target();
        $service = $this->service();

        $this->assertNull($service->refusal($admin, $target));
        $this->assertSame('self', $service->refusal($admin, $admin));
        $this->assertSame('not_superadmin', $service->refusal($target, $admin));
        $otherAdmin = User::query()->where('is_active', 1)->find($target->id);
        $otherAdmin->assignRole('superadmin');   // rolled back with the transaction
        $this->assertSame('target_superadmin', $service->refusal($admin, $otherAdmin->fresh()));
        $otherAdmin->removeRole('superadmin');

        $inactive = User::create(['username' => 'imp_inactive_'.uniqid(), 'password' => bcrypt('x-'.uniqid()), 'user_type' => 'Emp', 'is_active' => 0]);
        $this->assertSame('target_inactive', $service->refusal($admin, $inactive));

        $this->assertFalse($service->start($admin, $target, 'no')->ok, 'a reason of at least 5 characters is required');

        app(SettingsService::class)->set('security.impersonation_enabled', false);
        $this->assertSame('disabled', $service->refusal($admin, $target));
    }

    public function test_the_user_page_offers_login_as_only_to_a_superadmin(): void
    {
        $admin = $this->admin();
        $target = $this->target();

        $this->actingAs($admin, 'backpack')->get(backpack_url("org/user/{$target->id}/show"))
            ->assertOk()->assertSee('xl-login-as-modal', false)->assertSee(route('iam.impersonation.start', $target->id), false);

        $this->actingAs($admin, 'backpack')->get(backpack_url("org/user/{$admin->id}/show"))
            ->assertOk()->assertDontSee('xl-login-as-modal', false);
    }

    public function test_the_user_guide_article_shows_the_how_to_to_superadmins_only(): void
    {
        $help = app(HelpService::class);
        $article = $help->articles()['iam/login-as'] ?? $this->fail('resources/help/iam/login-as.md is missing or has invalid front matter');

        $this->assertStringContainsString('Log in as a user', $help->render($article, $this->admin()));
        $forUser = $help->render($article, $this->target());
        $this->assertStringContainsString('logged in as you', $forUser, 'every user can read what the notification means');
        $this->assertStringNotContainsString('Log in as a user', $forUser, 'the how-to is for superadmins only');
    }

    /** BUG-243: a screen locked while switched unlocks with the superadmin's own password, not the user's. */
    public function test_a_locked_screen_while_switched_unlocks_with_the_superadmins_password(): void
    {
        $admin = $this->admin();
        $target = $this->target();
        $admin->forceFill(['password' => Hash::make('Admin-pass-243!')])->saveQuietly();
        $target->forceFill(['password' => Hash::make('Target-pass-243!')])->saveQuietly();
        $locked = $this->switchedSession($admin, $target) + [SessionGuardService::LOCKED => true];

        $this->actingAs($admin, 'backpack')->withSession($locked)
            ->post(route('admin.session.unlock'), ['password' => 'Target-pass-243!'])
            ->assertSessionHasErrors('password');

        $this->actingAs($admin, 'backpack')->withSession($locked)
            ->post(route('admin.session.unlock'), ['password' => 'Admin-pass-243!'])
            ->assertSessionHasNoErrors()->assertSessionMissing(SessionGuardService::LOCKED);
    }

    /** Owner 06-10: "Login as…" in the user menu with a searchable picker; "Return to my account" there while switched. */
    public function test_the_user_menu_offers_login_as_to_superadmins_and_return_while_switched(): void
    {
        $admin = $this->admin();
        $target = $this->target();

        $this->actingAs($admin, 'backpack')->get(backpack_url('dashboard'))
            ->assertOk()->assertSee('xl-login-as-picker', false)->assertSee(route('iam.impersonation.users'), false);

        $this->flushSession();   // the superadmin's password hash would sign the next user out (AuthenticateSession)
        $this->actingAs($target, 'backpack')->get(backpack_url('dashboard'))
            ->assertOk()->assertDontSee('xl-login-as-picker', false);
        $this->flushSession();

        $switched = $this->actingAs($admin, 'backpack')->withSession($this->switchedSession($admin, $target))
            ->get(backpack_url('dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('xl-login-as-picker', (string) $switched);
        $this->assertGreaterThanOrEqual(2, substr_count((string) $switched, route('iam.impersonation.stop')), 'Return in the banner and the menu');
    }

    public function test_the_picker_searches_eligible_users_and_starts_with_the_pick(): void
    {
        $admin = $this->admin();
        $target = $this->target();

        $results = $this->actingAs($admin, 'backpack')
            ->getJson(route('iam.impersonation.users', ['q' => $target->getAttribute('username')]))->assertOk()->json('results');
        $this->assertContains($target->id, array_column($results, 'id'));
        $this->assertNotContains($admin->id, array_column($results, 'id'), 'never the superadmin themself');

        $this->flushSession();   // see the menu test
        $this->actingAs($target, 'backpack')->getJson(route('iam.impersonation.users', ['q' => 'bm']))->assertForbidden();
        $this->flushSession();

        $this->actingAs($admin, 'backpack')
            ->post(route('iam.impersonation.start-picked'), ['user_id' => $target->id, 'reason' => 'checking from the menu'])
            ->assertRedirect(backpack_url('dashboard'))
            ->assertSessionHas(ImpersonationService::SESSION_KEY.'.target_id', $target->id);
    }

    /** BUG-244: a stale config cache without the middleware must not leave "Login As" half-working. */
    public function test_the_switching_middleware_is_registered_even_when_the_config_lacks_it(): void
    {
        $router = app('router');
        $group = (string) config('backpack.base.middleware_key', 'admin');
        $router->middlewareGroup($group, array_values(array_diff($router->getMiddlewareGroups()[$group] ?? [], [ApplyImpersonation::class])));
        $this->assertNotContains(ApplyImpersonation::class, $router->getMiddlewareGroups()[$group], 'simulated stale config');

        ApplyImpersonation::register($router);

        $this->assertContains(ApplyImpersonation::class, $router->getMiddlewareGroups()[$group]);
        ApplyImpersonation::register($router);
        $this->assertSame(1, count(array_keys($router->getMiddlewareGroups()[$group], ApplyImpersonation::class)), 'never twice');
        $this->assertSame(UserResolver::class, config('audit.user.resolver'), 'the audit resolver is pinned in code');
    }

    public function test_a_non_superadmin_cannot_start(): void
    {
        $target = $this->target();
        $other = User::query()->where('is_active', 1)->where('id', '!=', $target->id)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail();

        $this->actingAs($target, 'backpack')
            ->post(route('iam.impersonation.start', $other->id), ['reason' => 'trying it out'])
            ->assertForbidden();
    }

    public function test_while_switched_the_request_has_the_targets_access_and_shows_the_banner(): void
    {
        $admin = $this->admin();
        $target = $this->target();

        $this->actingAs($admin, 'backpack')->get(backpack_url('system/audit-log'))->assertOk();

        $this->actingAs($admin, 'backpack')->withSession($this->switchedSession($admin, $target))
            ->get(backpack_url('system/audit-log'))->assertForbidden();

        $this->actingAs($admin, 'backpack')->withSession($this->switchedSession($admin, $target))
            ->get(backpack_url('dashboard'))->assertOk()
            ->assertSee('xl-impersonation-banner', false)
            ->assertSee(__('iam.impersonation.return'));
    }

    public function test_writes_and_audits_name_the_real_superadmin(): void
    {
        $admin = $this->admin();
        $target = $this->target();
        $this->actingAs($admin, 'backpack');
        session()->put($this->switchedSession($admin, $target));
        auth('backpack')->setUser($target);

        $actor = (new ReflectionMethod(BaseModel::class, 'resolveActorId'))->invoke(null);
        $this->assertSame($admin->id, $actor, 'created_by / updated_by are the superadmin');
        $this->assertSame($admin->id, UserResolver::resolve()?->getAuthIdentifier(), 'audits are the superadmin');

        $audit = Audit::query()->create(['user_type' => User::class, 'user_id' => $admin->id, 'event' => 'updated',
            'auditable_type' => User::class, 'auditable_id' => $target->id, 'old_values' => [], 'new_values' => []]);
        $this->assertStringContainsString('impersonating:'.$target->id, (string) $audit->tags);
    }

    public function test_the_switch_expires_ends_on_sign_out_and_can_be_switched_off(): void
    {
        $admin = $this->admin();
        $target = $this->target();
        $service = $this->service();
        $this->actingAs($admin, 'backpack');

        session()->put($this->switchedSession($admin, $target, now()->subMinutes($service->minutes() + 1)->toIso8601String()));
        $ended = null;
        $this->assertNull($service->current($ended));
        $this->assertSame('expiry', $ended);
        $this->assertFalse($service->isActive());
        $this->assertTrue(Audit::query()->where('event', ImpersonationService::EVENT_ENDED)->where('auditable_id', $target->id)->exists());

        session()->put($this->switchedSession($admin, $target));
        event(new Logout('backpack', $admin));
        $this->assertFalse($service->isActive(), 'signing out ends the switch');

        session()->put($this->switchedSession($admin, $target));
        app(SettingsService::class)->set('security.impersonation_enabled', false);
        $this->assertNull($service->current($ended));
        $this->assertSame('setting', $ended);
    }

    public function test_the_targets_own_account_actions_are_blocked_and_stop_returns(): void
    {
        $admin = $this->admin();
        $target = $this->target();
        $hash = $target->getAttribute('password');

        $this->actingAs($admin, 'backpack')->withSession($this->switchedSession($admin, $target))
            ->postJson(route('backpack.account.password'), ['old_password' => 'x', 'new_password' => 'Abcdef-12345', 'confirm_password' => 'Abcdef-12345'])
            ->assertForbidden()->assertJsonPath('code', 'IMPERSONATION_BLOCKED');
        $this->assertSame($hash, $target->fresh()->getAttribute('password'));

        $this->actingAs($admin, 'backpack')->withSession($this->switchedSession($admin, $target))
            ->post(route('iam.impersonation.stop'))
            ->assertRedirect()->assertSessionMissing(ImpersonationService::SESSION_KEY);
    }
}
