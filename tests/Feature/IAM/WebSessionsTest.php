<?php

namespace Tests\Feature\IAM;

use App\Models\IAM\DeviceSession;
use App\Models\IAM\WebSession;
use App\Models\User;
use App\Services\IAM\WebSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * To-do S9 (DEC-107): My account → Security → Sessions & devices. Every admin request records the browser; a browser
 * signed out from the card is ended on its next request; app devices lose their tokens; only the user's own rows move.
 */
class WebSessionsTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array{0: User, 1: User} two active non-superadmin users */
    private function users(): array
    {
        $users = User::query()->where('is_active', 1)->whereNotNull('person_code')->limit(20)->get()
            ->reject(fn (User $u) => $u->isSuperAdmin())->values();
        if ($users->count() < 2) {
            $this->markTestSkipped('Needs two active non-superadmin users.');
        }
        // BUG-256: start from no recorded browsers — the copy keeps rows from real sign-ins (rolled back with the test)
        WebSession::query()->whereIn('user_id', [$users[0]->id, $users[1]->id])->delete();

        return [$users[0], $users[1]];
    }

    /**
     * Opens My account as the user and keeps that session cookie for the following requests, like one browser (test
     * requests otherwise start a new session each time).
     */
    private function browse(User $user, array $query = []): TestResponse
    {
        $response = $this->actingAs($user, 'backpack')->get(route('backpack.account.info', $query));
        $cookie = $response->getCookie(config('session.cookie'));
        if ($cookie !== null) {
            $this->withCookie(config('session.cookie'), $cookie->getValue());
        }

        return $response;
    }

    /** A recorded browser of the user that is not the one the test is using. */
    private function otherBrowser(User $user, string $seed = 'other'): WebSession
    {
        return WebSession::query()->create([
            'user_id' => $user->id, 'session_hash' => hash('sha256', $seed.$user->id), 'device_label' => 'Firefox on Linux',
            'ip_address' => '10.0.0.9', 'last_active_at' => now(),
        ]);
    }

    public function test_an_admin_request_records_this_browser_and_my_account_lists_it(): void
    {
        [$user] = $this->users();
        $this->actingAs($user, 'backpack')
            ->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36')
            ->get(route('backpack.account.info', ['tab' => 'security']))
            ->assertOk()
            ->assertSee('Sessions &amp; devices', false)
            ->assertSee('This browser');

        $row = WebSession::query()->where('user_id', $user->id)->sole();
        $this->assertSame('Chrome on Windows', $row->device_label);
        $this->assertSame(64, strlen($row->session_hash));
        $this->assertNotSame(session()->getId(), $row->session_hash, 'the raw session id is never stored');
    }

    public function test_a_browser_signed_out_from_elsewhere_is_ended_on_its_next_request(): void
    {
        [$user] = $this->users();
        $this->browse($user)->assertOk();
        WebSession::query()->where('user_id', $user->id)->update(['signed_out_at' => now()]);

        $this->get(route('backpack.account.info'))->assertRedirect(route('backpack.auth.login'));
        $this->assertGuest('backpack');
    }

    public function test_the_user_signs_out_another_of_their_browsers_but_never_this_one_or_someone_elses(): void
    {
        [$user, $other] = $this->users();
        $mine = $this->otherBrowser($user);
        $theirs = $this->otherBrowser($other);
        $this->browse($user)->assertOk();
        $current = WebSession::query()->where('user_id', $user->id)->whereKeyNot($mine->id)->sole();

        $this->delete(route('admin.account.sessions.destroy', $mine->id))->assertRedirect(route('backpack.account.info', ['tab' => 'security']));
        $this->assertNotNull($mine->fresh()->signed_out_at);

        $this->delete(route('admin.account.sessions.destroy', $theirs->id));
        $this->assertNull($theirs->fresh()->signed_out_at, "another user's session is not touched");

        $this->delete(route('admin.account.sessions.destroy', $current->id));
        $this->assertNull($current->fresh()->signed_out_at, 'the browser in use signs out with Sign out, not here');
    }

    public function test_signing_out_an_app_device_deletes_its_tokens_and_everywhere_else_keeps_this_browser(): void
    {
        [$user] = $this->users();
        $phone = DeviceSession::query()->create(['user_id' => $user->id, 'device_id' => 'test-phone', 'device_name' => 'Test phone', 'platform' => 'android', 'last_active_at' => now()]);
        $tablet = DeviceSession::query()->create(['user_id' => $user->id, 'device_id' => 'test-tablet', 'device_name' => 'Test tablet', 'platform' => 'ios', 'last_active_at' => now()]);
        $user->createToken('phone', ['*', 'device_id:test-phone']);
        $user->createToken('tablet', ['*', 'device_id:test-tablet']);
        $browser = $this->otherBrowser($user);

        $this->browse($user, ['tab' => 'security'])->assertSee('Test phone');

        $this->delete(route('admin.account.devices.destroy', $phone->id));
        $this->assertSoftDeleted($phone);
        $this->assertSame(['tablet'], $user->tokens()->pluck('name')->all());

        $this->delete(route('admin.account.sessions.destroy-others'));
        $this->assertSoftDeleted($tablet);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotNull($browser->fresh()->signed_out_at);
        $this->get(route('backpack.account.info'))->assertOk();   // this browser is still signed in
    }

    public function test_a_normal_sign_out_and_a_password_change_mark_the_rows(): void
    {
        [$user] = $this->users();
        $user->forceFill(['password' => Hash::make('OldPass123'), 'password_changed_at' => now()])->save();
        $browser = $this->otherBrowser($user);
        $this->browse($user)->assertOk();

        $this->post(route('backpack.account.password'), ['current_password' => 'OldPass123', 'new_password' => 'NewPass456', 'new_password_confirmation' => 'NewPass456'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($browser->fresh()->signed_out_at);

        $current = WebSession::query()->where('user_id', $user->id)->whereKeyNot($browser->id)->sole();
        $this->assertNull($current->signed_out_at);
        $this->post(route('backpack.auth.logout'));
        $this->assertNotNull($current->fresh()->signed_out_at);
    }

    public function test_rows_unused_for_the_retention_period_are_purged(): void
    {
        [$user] = $this->users();
        $old = $this->otherBrowser($user, 'old');
        $old->forceFill(['last_active_at' => now()->subDays(WebSessionService::RETENTION_DAYS + 1)])->save();
        $recent = $this->otherBrowser($user, 'recent');

        app(WebSessionService::class)->purge();

        $this->assertNull(WebSession::query()->withTrashed()->find($old->id));
        $this->assertNotNull($recent->fresh());
    }
}
