<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Models\Admin\Employee;
use App\Models\CRM\Enquiry;
use App\Models\User;
use App\Models\Utilities\Noty\Notification;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use App\Services\OrgService;
use App\Services\Platform\Chat\ChatService;
use App\Services\Platform\Settings\SettingsService;
use App\Services\Sales\Chat\RecordChatService;
use App\Services\Sales\Enquiry\EnquiryService;
use App\Services\Sales\Enquiry\EnquiryTeamAccessService;
use App\Support\Facades\Chat;
use App\Support\Facades\DataScope;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-317: an enquiry's chats follow the reporting chain — the owner and everyone above the owner see its WhatsApp
 * conversations and team chat, a peer team does not, unlinked conversations stay open to every inbox user; an internal
 * remark is seen by its writer and the writer's managers, not by the writer's reports. DEC-319: the floating chat window
 * of the record pages follows the same rule.
 */
class EnquiryTeamAccessTest extends TestCase
{
    use DatabaseTransactions;

    private User $consultant;

    private User $manager;

    private User $peer;

    protected function setUp(): void
    {
        parent::setUp();
        // a manager with a direct report (both active users) and a user outside the manager's team
        $pair = Employee::query()->whereNotNull('reporting_manager_code')->where('reporting_manager_code', '!=', '')->where('employment_status', 'active')
            ->orderBy('code')->limit(400)->get()
            ->map(fn (Employee $e) => [User::query()->where('emp_code', $e->code)->where('is_active', 1)->first(),
                User::query()->where('emp_code', $e->reporting_manager_code)->where('is_active', 1)->first()])
            ->first(fn (array $p) => $p[0] && $p[1] && ! $p[0]->isSuperAdmin() && ! $p[1]->isSuperAdmin()
                && ! $p[0]->can('utl.chat.moderate') && ! $p[1]->can('utl.chat.moderate'));
        if (! $pair) {
            $this->markTestSkipped('No reporting pair of active users in xlrm_testing.');
        }
        [$this->consultant, $this->manager] = $pair;
        $team = OrgService::teamOf($this->manager)['ids'];
        $peer = User::query()->where('is_active', 1)->whereNotNull('emp_code')->whereNotIn('id', $team)->orderBy('id')->limit(200)->get()
            ->first(fn (User $u) => ! $u->isSuperAdmin() && ! $u->can('utl.chat.moderate')
                && ! in_array($this->manager->id, OrgService::teamOf($u)['ids'], true));
        if (! $peer) {
            $this->markTestSkipped('No user outside the team in xlrm_testing.');
        }
        $this->peer = $peer;
    }

    public function test_the_owner_and_the_upline_see_the_enquiry_chats_and_a_peer_does_not(): void
    {
        $owned = $this->enquiry($this->consultant);
        $managers = $this->enquiry($this->manager);
        $access = app(EnquiryTeamAccessService::class);

        $this->assertTrue($access->canSee($this->consultant, $owned));
        $this->assertTrue($access->canSee($this->manager, $owned), 'the manager is above the owner');
        $this->assertFalse($access->canSee($this->peer, $owned), 'another team');
        $this->assertFalse($access->canSee($this->consultant, $managers), 'a report does not see the manager\'s own enquiry');

        $account = WabaAccount::create(['code' => 'WA'.random_int(9000, 9999), 'provider' => 'JSCORETECH', 'name' => 'ZQ Team', 'display_phone' => '+91 90000 00000',
            'access_token' => 'test-token', 'is_active' => true]);
        $codes = [];
        foreach (['owned' => 'XENQ-'.$owned->id, 'managers' => 'XENQ-'.$managers->id, 'unlinked' => null] as $key => $ref) {
            $codes[$key] = WabaConversation::create(['code' => 'WV9'.random_int(1000000, 9999999), 'account_code' => $account->code,
                'phone' => '9190'.random_int(10000000, 99999999), 'enquiry_ref' => $ref, 'link_status' => $ref ? 'LINKED' : 'UNMATCHED'])->code;
        }
        $visible = fn (User $u) => DataScope::off(fn () => $access->scopeConversations(WabaConversation::query()->where('account_code', $account->code), $u)
            ->pluck('code')->all(), 'test: the team rule alone');

        $this->assertEqualsCanonicalizing([$codes['owned'], $codes['unlinked']], $visible($this->consultant));
        $this->assertEqualsCanonicalizing(array_values($codes), $visible($this->manager));
        $this->assertEqualsCanonicalizing([$codes['unlinked']], $visible($this->peer));
    }

    public function test_an_internal_remark_is_seen_by_the_writer_and_the_upline_only(): void
    {
        $enquiry = $this->enquiry($this->consultant);
        Chat::remark($enquiry, 'ZQ consultant note', null, null, true, $this->consultant->id);
        Chat::remark($enquiry, 'ZQ manager note', null, null, true, $this->manager->id);
        $internal = fn (User $u) => collect(Chat::timeline($enquiry, $u->id)['remarks'])->pluck('body')->filter(fn ($b) => str_starts_with((string) $b, 'ZQ '))->sort()->values()->all();

        $this->assertSame(['ZQ consultant note', 'ZQ manager note'], $internal($this->manager));
        $this->assertSame(['ZQ consultant note'], $internal($this->consultant), 'the report does not see the manager\'s internal note');
        $this->assertSame([], $internal($this->peer));
    }

    /** DEC-319: the floating chat mounts on the record page for the team only, and its window body opens for them only. */
    public function test_the_floating_chat_opens_for_the_team_only(): void
    {
        $enquiry = $this->enquiry($this->consultant);
        Chat::remark($enquiry, 'ZQ floating note', null, null, true, $this->consultant->id);
        foreach ([$this->manager, $this->peer] as $user) {
            $user->givePermissionTo('sls.enqr.vw');
        }
        $chats = app(RecordChatService::class);

        // DEC-360: the consultant's internal note is unseen for the manager above them
        $mount = DataScope::off(fn () => $chats->mount($this->manager->fresh(), 'sales.enquiry.view', ['id' => (string) $enquiry->id]), 'test: the team rule alone');
        $this->assertSame(['type' => 'ENQUIRY', 'id' => $enquiry->id, 'url' => route('sales.chat.panel', ['ENQUIRY', $enquiry->id]), 'unread' => 1,
            'mentions' => 0, 'unread_url' => route('sales.chat.unread', ['ENQUIRY', $enquiry->id]), 'seen_url' => route('sales.chat.seen', ['ENQUIRY', $enquiry->id])], $mount);
        $this->assertNull(DataScope::off(fn () => $chats->mount($this->peer->fresh(), 'sales.enquiry.view', ['id' => (string) $enquiry->id]), 'test'));

        $panel = fn (User $u) => DataScope::off(function () use ($u, $enquiry) {
            $this->flushSession();
            $this->app['auth']->guard('backpack')->setUser($u->fresh());

            return $this->get(route('sales.chat.panel', ['ENQUIRY', $enquiry->id]));
        }, 'test: the team rule alone');

        $panel($this->manager)->assertOk()->assertSee('WhatsApp')->assertSee('ZQ floating note');
        $panel($this->peer)->assertNotFound();
    }

    /**
     * DEC-360: the bubble counts what each user has not seen — customer WhatsApp messages and colleagues' team notes (an
     *
     * @mention flagged) — and a tab seen by one user stays unseen for another.
     */
    public function test_the_bubble_counts_what_each_user_has_not_seen(): void
    {
        $enquiry = $this->enquiry($this->consultant);
        foreach ([$this->manager, $this->consultant] as $user) {
            $user->givePermissionTo(['sls.enqr.vw', 'waba.winb.mg']);
        }
        $account = WabaAccount::create(['code' => 'WA'.random_int(9000, 9999), 'provider' => 'JSCORETECH', 'name' => 'ZQ Badge', 'display_phone' => '+91 90000 00000',
            'access_token' => 'test-token', 'is_active' => true]);
        $conversation = WabaConversation::create(['code' => 'WV9'.random_int(1000000, 9999999), 'account_code' => $account->code, 'phone' => '91'.$enquiry->mobile,
            'enquiry_ref' => 'XENQ-'.$enquiry->id, 'link_status' => 'LINKED', 'unread_count' => 3, 'last_inbound_at' => now(), 'last_message_at' => now()]);
        foreach (['Hi', 'Price?', 'Call me'] as $text) {
            WabaMessage::create(['conversation_code' => $conversation->code, 'account_code' => $account->code, 'direction' => 'IN', 'type' => 'text', 'body' => $text, 'status' => 'RECEIVED']);
        }
        WabaMessage::create(['conversation_code' => $conversation->code, 'account_code' => $account->code, 'direction' => 'OUT', 'type' => 'text', 'body' => 'ours, never counted', 'status' => 'SENT']);
        Chat::remark($enquiry, 'Please call back @'.$this->manager->username, null, null, false, $this->consultant->id);
        $chats = app(RecordChatService::class);
        $as = fn (User $u, \Closure $run) => DataScope::off(function () use ($u, $run) {
            $this->flushSession();
            $this->app['auth']->guard('backpack')->setUser($u->fresh());

            return $run();
        }, 'test: the team rule alone');
        $unread = fn (User $u) => $as($u, fn () => $this->getJson(route('sales.chat.unread', ['ENQUIRY', $enquiry->id]))->assertOk()->json());
        $seen = fn (User $u, string $tab) => $as($u, fn () => $this->postJson(route('sales.chat.seen', ['ENQUIRY', $enquiry->id]), ['tab' => $tab])->assertOk());

        $mount = DataScope::off(fn () => $chats->mount($this->manager->fresh(), 'sales.enquiry.view', ['id' => (string) $enquiry->id]), 'test: the team rule alone');
        $this->assertSame([4, 1], [$mount['unread'] ?? null, $mount['mentions'] ?? null], '3 customer messages + the note that mentions the manager');
        $this->assertSame(['unread' => 4, 'whatsapp' => 3, 'team' => 1, 'mentions' => 1], $unread($this->manager));
        $this->assertSame(['unread' => 3, 'whatsapp' => 3, 'team' => 0, 'mentions' => 0], $unread($this->consultant), 'own notes never count');

        $seen($this->manager, 'WA');
        $this->assertSame(['unread' => 1, 'whatsapp' => 0, 'team' => 1, 'mentions' => 1], $unread($this->manager));
        $seen($this->manager, 'TEAM');
        $this->assertSame(0, $unread($this->manager)['unread']);
        $this->assertSame(3, $unread($this->consultant)['unread'], 'seen by the manager only');

        $as($this->manager, fn () => $this->postJson(route('sales.chat.seen', ['ENQUIRY', $enquiry->id]), ['tab' => 'OTHER'])->assertNotFound());
        $as($this->peer, fn () => $this->getJson(route('sales.chat.unread', ['ENQUIRY', $enquiry->id]))->assertNotFound());
        $as($this->peer, fn () => $this->postJson(route('sales.chat.seen', ['ENQUIRY', $enquiry->id]), ['tab' => 'WA'])->assertNotFound());
    }

    /** DEC-357: @mentions offer the user's upline and downline and the record's owners (with their upline), never the user. */
    public function test_mentions_offer_the_upline_downline_and_record_owners(): void
    {
        $enquiry = $this->enquiry($this->consultant);
        $chats = app(RecordChatService::class);
        $names = fn (User $u) => array_map('strtolower', array_column($chats->mentionables($u, $enquiry), 'username'));

        $forManager = $names($this->manager);
        $this->assertContains(strtolower($this->consultant->username), $forManager, 'downline and record owner');
        $this->assertNotContains(strtolower($this->manager->username), $forManager, 'never the user');

        $forConsultant = $names($this->consultant);
        $this->assertContains(strtolower($this->manager->username), $forConsultant, 'upline');
        $this->assertNotContains(strtolower($this->peer->username), $forConsultant, 'another team');

        $row = collect($chats->mentionables($this->manager, $enquiry))->firstWhere('username', $this->consultant->username);
        $this->assertSame((string) ($this->consultant->display_name ?: $this->consultant->username), $row['name']);
    }

    /** DEC-357: a stored @username shows as a highlighted @Name; the text is escaped; unknown words stay as typed. */
    public function test_mentions_render_as_names_and_text_stays_escaped(): void
    {
        $chats = app(RecordChatService::class);
        $names = $chats->mentionNames(['Call @'.$this->manager->username.' now', null]);
        $html = RecordChatService::mentionHtml('<b>Call</b> @'.$this->manager->username.' and @nobody-zq', $names);

        $this->assertStringContainsString('&lt;b&gt;Call&lt;/b&gt;', $html);
        $this->assertStringContainsString('<span class="xl-mention" title="@'.$this->manager->username.'">@'.e($names[strtolower($this->manager->username)]).'</span>', $html);
        $this->assertStringContainsString('@nobody-zq', $html);
    }

    /** BUG-348: a display name is free text — HTML in it is shown as text, never run. */
    public function test_a_mentioned_display_name_is_escaped(): void
    {
        $html = RecordChatService::mentionHtml('Ask @zq.user', ['zq.user' => '<img src=x onerror=alert(1)>']);

        $this->assertStringContainsString('@&lt;img src=x onerror=alert(1)&gt;</span>', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    /**
     * DEC-357 / DEC-363: an internal note on the WhatsApp chat shows in the Chat tab between the messages; @mentions belong
     * to the Internal Chat only — on the WhatsApp chat the text stays as typed and nobody is notified as mentioned.
     */
    public function test_an_internal_note_on_the_whatsapp_chat_shows_in_the_chat_tab_without_mentions(): void
    {
        $enquiry = $this->enquiry($this->consultant);
        $this->manager->givePermissionTo(['sls.enqr.vw', 'waba.winb.mg']);
        $account = WabaAccount::create(['code' => 'WA'.random_int(9000, 9999), 'provider' => 'JSCORETECH', 'name' => 'ZQ Notes', 'display_phone' => '+91 90000 00000',
            'access_token' => 'test-token', 'is_active' => true]);
        $conversation = WabaConversation::create(['code' => 'WV9'.random_int(1000000, 9999999), 'account_code' => $account->code, 'phone' => '91'.$enquiry->mobile,
            'enquiry_ref' => 'XENQ-'.$enquiry->id, 'link_status' => 'LINKED', 'last_inbound_at' => now(), 'last_message_at' => now()]);
        Chat::remark($conversation, 'ZQ please call @'.$this->consultant->username, null, null, false, $this->manager->id);
        $mentionedOn = fn (string $type) => Notification::query()->where('user_id', $this->consultant->id)->where('reference_type', $type)
            ->where('title', 'like', '%mentioned you%')->count();
        $this->assertSame(0, $mentionedOn('WA_CHAT'), 'no @mention on a WhatsApp chat');
        Chat::remark($enquiry, 'ZQ internal @'.$this->consultant->username, null, null, false, $this->manager->id);
        $this->assertSame(1, $mentionedOn((string) app(ChatService::class)->refType($enquiry)), 'the Internal Chat keeps @mentions');

        DataScope::off(function () use ($enquiry) {
            $this->flushSession();
            $this->app['auth']->guard('backpack')->setUser($this->manager->fresh());
            $this->get(route('sales.chat.panel', ['ENQUIRY', $enquiry->id]))->assertOk()
                ->assertSee('Internal note')->assertSee('Internal Chat')->assertDontSee('>Team<', false)
                ->assertSee('ZQ please call @'.$this->consultant->username, false)
                ->assertSee('data-note-type="WA_CHAT"', false);
        }, 'test: the team rule alone');
    }

    /** DEC-357 (1.126): starting a chat from the window is refused without a mobile / account, or for another team. */
    public function test_start_chat_from_the_window_is_refused_when_not_possible(): void
    {
        $enquiry = $this->enquiry($this->consultant);
        foreach ([$this->manager, $this->peer] as $user) {
            $user->givePermissionTo(['sls.enqr.vw', 'waba.winb.mg']);
        }
        $post = fn (User $u, array $data) => DataScope::off(function () use ($u, $data, $enquiry) {
            $this->flushSession();
            $this->app['auth']->guard('backpack')->setUser($u->fresh());

            return $this->postJson(route('sales.chat.start', ['ENQUIRY', $enquiry->id]), $data);
        }, 'test: the team rule alone');

        $post($this->manager, ['account_code' => 'ZQ-NONE', 'template_code' => 'X'])->assertStatus(422)->assertJsonValidationErrors('account_code');
        $post($this->peer, ['account_code' => 'ZQ-NONE', 'template_code' => 'X'])->assertStatus(422);
    }

    /** DEC-358 (1.128): the default first-message template — most specific key wins; blank or absent = no default. */
    public function test_the_default_first_template_follows_screen_and_segment(): void
    {
        app(SettingsService::class)->set('whatsapp.first_templates', ['*' => 'hello_any', 'enquiry' => 'hello_enquiry', 'PV' => 'hello_pv', 'ENQUIRY.CV' => 'hello_enquiry_cv']);
        $chats = app(RecordChatService::class);

        $this->assertSame('hello_enquiry_cv', $chats->firstTemplate('ENQUIRY', 'cv'));
        $this->assertSame('hello_pv', $chats->firstTemplate('ENQUIRY', 'PV'));
        $this->assertSame('hello_enquiry', $chats->firstTemplate('ENQUIRY', null));
        $this->assertSame('hello_any', $chats->firstTemplate('BOOKING', 'BEV'));

        app(SettingsService::class)->set('whatsapp.first_templates', ['*' => '']);
        $this->assertNull($chats->firstTemplate('ENQUIRY', 'PV'));
    }

    /** DEC-319: the record of a page comes from its route name and `{id}`; other pages get no chat. */
    public function test_the_record_of_a_page_comes_from_its_route(): void
    {
        $chats = app(RecordChatService::class);

        $this->assertSame(['type' => 'BOOKING', 'id' => 42], $chats->forRoute('sales.booking.kyc.edit', ['id' => '42']));
        $this->assertSame(['type' => 'OTF', 'id' => 7], $chats->forRoute('sales.enquiry.otf.show', ['id' => 7]));
        $this->assertSame(['type' => 'QUOTE', 'id' => 3], $chats->forRoute('sales.quotation.edit', ['id' => '3']));
        $this->assertSame(['type' => 'ENQUIRY', 'id' => 9], $chats->forRoute('sales.enquiry.view', ['id' => '9']));
        $this->assertNull($chats->forRoute('sales.enquiry.import.status', ['id' => '9']));
        $this->assertNull($chats->forRoute('sales.booking.index', []));
        $this->assertNull($chats->forRoute('org.branch.edit', ['id' => '1']));
    }

    /** An enquiry whose sales consultant is the user. */
    private function enquiry(User $owner): Enquiry
    {
        $this->app['auth']->guard('backpack')->setUser($owner);

        return app(EnquiryService::class)->update(
            app(EnquiryService::class)->create(['mobile' => '90'.random_int(10000000, 99999999), 'name' => 'Team Access Check', 'source_code' => 'walkin']),
            ['x8_sc_code' => $owner->emp_code],
        );
    }
}
