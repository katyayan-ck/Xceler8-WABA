<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Models\Admin\Employee;
use App\Models\CRM\Enquiry;
use App\Models\User;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaConversation;
use App\Services\OrgService;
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

        $mount = DataScope::off(fn () => $chats->mount($this->manager->fresh(), 'sales.enquiry.view', ['id' => (string) $enquiry->id]), 'test: the team rule alone');
        $this->assertSame(['type' => 'ENQUIRY', 'id' => $enquiry->id, 'url' => route('sales.chat.panel', ['ENQUIRY', $enquiry->id]), 'unread' => 0], $mount);
        $this->assertNull(DataScope::off(fn () => $chats->mount($this->peer->fresh(), 'sales.enquiry.view', ['id' => (string) $enquiry->id]), 'test'));

        $panel = fn (User $u) => DataScope::off(function () use ($u, $enquiry) {
            $this->flushSession();
            $this->app['auth']->guard('backpack')->setUser($u->fresh());

            return $this->get(route('sales.chat.panel', ['ENQUIRY', $enquiry->id]));
        }, 'test: the team rule alone');

        $panel($this->manager)->assertOk()->assertSee('WhatsApp')->assertSee('ZQ floating note');
        $panel($this->peer)->assertNotFound();
    }

    /** DEC-333: the bubble counts the unread customer messages of the record's chat; opening the window reads them. */
    public function test_the_bubble_counts_unread_messages_until_the_window_opens(): void
    {
        $enquiry = $this->enquiry($this->consultant);
        $this->manager->givePermissionTo(['sls.enqr.vw', 'waba.winb.mg']);
        $account = WabaAccount::create(['code' => 'WA'.random_int(9000, 9999), 'provider' => 'JSCORETECH', 'name' => 'ZQ Badge', 'display_phone' => '+91 90000 00000',
            'access_token' => 'test-token', 'is_active' => true]);
        $conversation = WabaConversation::create(['code' => 'WV9'.random_int(1000000, 9999999), 'account_code' => $account->code, 'phone' => '91'.$enquiry->mobile,
            'enquiry_ref' => 'XENQ-'.$enquiry->id, 'link_status' => 'LINKED', 'unread_count' => 3, 'last_inbound_at' => now(), 'last_message_at' => now()]);
        $chats = app(RecordChatService::class);

        $mount = DataScope::off(fn () => $chats->mount($this->manager->fresh(), 'sales.enquiry.view', ['id' => (string) $enquiry->id]), 'test: the team rule alone');
        $this->assertSame(3, $mount['unread'] ?? null);

        DataScope::off(function () use ($enquiry) {
            $this->flushSession();
            $this->app['auth']->guard('backpack')->setUser($this->manager->fresh());
            $this->get(route('sales.chat.panel', ['ENQUIRY', $enquiry->id]))->assertOk();
        }, 'test: the team rule alone');
        $this->assertSame(0, $conversation->fresh()->unread_count);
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
