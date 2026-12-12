<?php

declare(strict_types=1);

namespace Tests\Feature\Waba;

use App\Models\CRM\EnquiryFilter;
use App\Models\User;
use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaMessage;
use App\Services\EnquiryReferenceService;
use App\Services\Platform\Comms\ContactService;
use App\Services\Platform\Settings\SettingsService;
use App\Services\Sales\Enquiry\WhatsappEnquiryService;
use App\Services\Waba\WabaCampaignService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * 22-11-2026: campaign contacts from CSV, paste and a saved enquiry filter (one normaliser, de-duplicated, opt-outs),
 * the preview before confirming, Send now / Schedule through the queue and scheduler, and no duplicate sends on retries,
 * concurrent workers or timeouts (reconciled from the status webhook). Meta is faked: nothing leaves the test.
 */
class WabaCampaignTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->superadmin(), 'backpack');
        $this->fakeMeta();
    }

    public function test_csv_and_paste_contacts_are_normalised_deduplicated_and_previewed_before_saving(): void
    {
        $account = $this->account();
        $template = $this->template($account);
        $csv = UploadedFile::fake()->createWithContent('contacts.csv', "Phone,Name,Model\n9876543210,Amit,Thar\n+91 98765-43210,Amit again,Thar\n12345,Bad,X\n09812345678,Neha,XUV\n");
        $base = ['name' => 'ZQ CSV', 'account_code' => $account->code, 'template_code' => $template->code];

        $preview = $this->post(route('waba.campaigns.preview'), $base + ['purpose_code' => 'NEW_ENQUIRY', 'contact_source' => 'EXCEL', 'contacts_file' => $csv], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertSame([2, 1, 1], [$preview['recipients'], $preview['invalid'], $preview['duplicates']]);
        $this->assertSame(['Model'], $preview['columns']);
        $this->assertSame(['Body {{1}}'], $preview['variables']);
        $this->assertSame(0, WabaCampaign::query()->where('name', 'ZQ CSV')->count(), 'the preview saves nothing');

        $this->post(route('waba.campaigns.store'), $base + ['purpose_code' => 'NEW_ENQUIRY', 'contact_source' => 'EXCEL', 'contacts_file' => $csv])->assertRedirect();
        $campaign = WabaCampaign::query()->where('name', 'ZQ CSV')->firstOrFail();
        $this->assertSame(['919812345678', '919876543210'], WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->orderBy('phone')->pluck('phone')->all());
        $this->assertSame(2, $campaign->invalid_count);

        // pasted numbers in other spellings end up the same
        $this->post(route('waba.campaigns.store'), ['name' => 'ZQ Paste'] + $base + ['purpose_code' => 'NEW_ENQUIRY', 'contact_source' => 'PASTE', 'contacts_text' => "98765 43210, Amit\n0981-234-5678\n919876543210"])->assertRedirect();
        $paste = WabaCampaign::query()->where('name', 'ZQ Paste')->firstOrFail();
        $this->assertSame(['919812345678', '919876543210'], WabaCampaignRecipient::query()->where('campaign_code', $paste->code)->orderBy('phone')->pluck('phone')->all());
    }

    public function test_contacts_from_a_saved_enquiry_filter_keep_their_enquiry_and_need_the_audience_permission(): void
    {
        $account = $this->account();
        $template = $this->template($account);
        $wa = app(WhatsappEnquiryService::class);
        $older = $wa->createCampaignEnquiry('ZQ-SRC', '9876500011', 'Old Name', ['lead_datetime' => '2031-01-02 10:00']);
        $newer = $wa->createCampaignEnquiry('ZQ-SRC', '9876500011', 'New Name', ['lead_datetime' => '2031-01-03 10:00'], null, false);   // a second one on purpose
        $other = $wa->createCampaignEnquiry('ZQ-SRC', '+91 98765 00012', 'Other', ['lead_datetime' => '2031-01-04 10:00']);
        $filter = EnquiryFilter::create(['name' => 'ZQ 2031 audience', 'filters' => ['enquiry_date' => ['from' => '2031-01-01', 'to' => '2031-01-31']], 'is_active' => true]);
        $data = ['name' => 'ZQ Filter', 'account_code' => $account->code, 'template_code' => $template->code, 'purpose_code' => 'NEW_ENQUIRY', 'contact_source' => 'ENQUIRY', 'enquiry_filter_name' => $filter->name];

        $preview = $this->post(route('waba.campaigns.preview'), $data, ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertSame([2, 1], [$preview['recipients'], $preview['duplicates']]);

        $this->post(route('waba.campaigns.store'), $data)->assertRedirect();
        $campaign = WabaCampaign::query()->where('name', 'ZQ Filter')->firstOrFail();
        $this->assertSame('ENQUIRY', $campaign->contact_source);
        $this->assertNotContains('Enquiry', (array) $campaign->columns);
        $rows = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->get()->keyBy('phone');
        $ref = fn ($e) => app(EnquiryReferenceService::class)->toReference((int) $e->id);
        $this->assertSame([$ref($newer), 'New Name'], [$rows['919876500011']->enquiry_ref, $rows['919876500011']->name], 'the newest enquiry wins');
        $this->assertSame($ref($other), $rows['919876500012']->enquiry_ref);
        $this->assertNotSame($ref($older), $rows['919876500011']->enquiry_ref);

        // the enquiry filter's permission rule: a user without sls.wcmp.mg / sls.wcmp.broadcast cannot use saved filters
        $sales = User::query()->whereDoesntHave('roles', fn ($q) => $q->where('name', 'superadmin'))->where('is_active', 1)->get()
            ->first(fn (User $u) => ! $u->can('sls.wcmp.mg') && ! $u->can('sls.wcmp.broadcast'));
        if (! $sales) {
            $this->markTestSkipped('No active user without the audience permissions in xlrm_testing.');
        }
        $sales->givePermissionTo('waba.wcam.mg');
        $this->actAs($sales);
        $this->post(route('waba.campaigns.preview'), $data, ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('enquiry_filter_name');
    }

    /** MOM 6: never more campaign messages per minute and account than Settings `whatsapp.send_per_minute`. */
    public function test_sending_stops_at_the_per_minute_limit_and_continues_in_the_next_window(): void
    {
        app(SettingsService::class)->set('whatsapp.send_per_minute', 2);
        $account = $this->account();
        $campaign = $this->sentCampaign($account, $this->template($account), "9876500041, A\n9876500042, B\n9876500043, C");

        $count = fn (string $status) => WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('status', $status)->count();
        $this->assertSame([2, 1], [$count('SENT'), $count('PENDING')], 'two this minute, the third waits');
        $service = app(WabaCampaignService::class);
        $this->assertSame('wait', $service->sendNextBatch($campaign->code));
        $this->assertGreaterThan(0, $service->secondsUntilSendable($account->code));

        RateLimiter::clear('waba-send:'.$account->code);   // the next minute
        $this->assertSame('done', $service->sendNextBatch($campaign->code));
        $this->assertSame([3, 'COMPLETED'], [$count('SENT'), $campaign->refresh()->status]);
    }

    public function test_scheduled_campaign_starts_from_the_scheduler_sends_once_per_contact_and_skips_opt_outs(): void
    {
        $account = $this->account();
        $template = $this->template($account);
        app(ContactService::class)->suppress('WHATSAPP', '+919876500003', 'STOP');
        $this->post(route('waba.campaigns.store'), ['name' => 'ZQ Sched', 'account_code' => $account->code, 'template_code' => $template->code,
            'purpose_code' => 'NEW_ENQUIRY', 'contact_source' => 'PASTE', 'contacts_text' => "9876500001, Amit\n9876500002, Neha\n9876500003, Opted"])->assertRedirect();
        $campaign = WabaCampaign::query()->where('name', 'ZQ Sched')->firstOrFail();

        $at = now()->addHour()->format('Y-m-d H:i');
        $this->post(route('waba.campaigns.launch', $campaign->code), ['mode' => 'schedule', 'scheduled_at' => $at])->assertRedirect();
        $this->assertSame('SCHEDULED', $campaign->refresh()->status);
        $this->assertSame(Carbon::parse($at, config('app.timezone'))->format('Y-m-d H:i'), $campaign->scheduled_at->format('Y-m-d H:i'));
        $this->artisan('waba:start-scheduled')->assertSuccessful();
        $this->assertSame('SCHEDULED', $campaign->refresh()->status, 'not due yet');
        $this->assertSame([], $this->sentMessages());

        $this->travel(61)->minutes();
        $this->artisan('waba:start-scheduled')->assertSuccessful();   // the queue is sync in tests: the batches run now
        $this->artisan('waba:start-scheduled')->assertSuccessful();   // a second scheduler run starts nothing again

        $campaign->refresh();
        $this->assertSame('COMPLETED', $campaign->status);
        $by = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->pluck('status', 'phone');
        $this->assertSame(['919876500001' => 'SENT', '919876500002' => 'SENT', '919876500003' => 'SKIPPED'], $by->sortKeys()->all());
        $sent = $this->sentMessages();
        $this->assertCount(2, $sent, 'one send per contact, none to the opted-out number');
        $this->assertStringStartsWith(WabaCampaignRecipient::CALLBACK_PREFIX, $sent[0]['biz_opaque_callback_data']);
        $this->assertSame('Amit', $sent[0]['template']['components'][0]['parameters'][0]['text']);
        $this->assertSame(2, WabaMessage::query()->where('campaign_code', $campaign->code)->count(), 'the sends appear in the inbox threads');

        // a retried / duplicated job finds nothing to send
        app(WabaCampaignService::class)->sendNextBatch($campaign->code);
        $this->assertCount(2, $this->sentMessages());
    }

    public function test_rows_claimed_by_another_worker_are_never_sent_twice(): void
    {
        $account = $this->account();
        $template = $this->template($account);
        $this->post(route('waba.campaigns.store'), ['name' => 'ZQ Claim', 'account_code' => $account->code, 'template_code' => $template->code,
            'purpose_code' => 'NEW_ENQUIRY', 'contact_source' => 'PASTE', 'contacts_text' => "9876500001, A\n9876500002, B"])->assertRedirect();
        $campaign = WabaCampaign::query()->where('name', 'ZQ Claim')->firstOrFail();
        $campaign->update(['status' => 'RUNNING']);
        // another worker holds the first row
        $first = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->orderBy('id')->firstOrFail();
        $first->update(['status' => 'SENDING', 'claim_token' => 'other-worker']);

        app(WabaCampaignService::class)->sendNextBatch($campaign->code);

        $this->assertSame(['919876500002'], array_column($this->sentMessages(), 'to'));
        $this->assertSame(['SENDING', 'other-worker'], [$first->refresh()->status, $first->claim_token]);
    }

    public function test_a_timed_out_send_is_not_resent_and_is_reconciled_from_the_status_webhook(): void
    {
        $account = $this->account();
        $template = $this->template($account);
        $calls = 0;
        $this->fakeMeta(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('cURL error 28: Operation timed out after 30001 milliseconds');
        });
        $campaign = $this->sentCampaign($account, $template, '9876500001, Amit');
        $recipient = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->firstOrFail();
        $this->assertSame(['UNCONFIRMED', 'TIMEOUT'], [$recipient->status, $recipient->error_code]);
        $this->assertSame('COMPLETED', $campaign->status, 'an unconfirmed contact does not hold the campaign open');

        // a later batch run (retry, restart) does not send it again
        $campaign->update(['status' => 'RUNNING']);
        app(WabaCampaignService::class)->sendNextBatch($campaign->code);
        $this->assertSame(1, $calls, 'one attempt only');
        // re-queueing waits for the delivery report first
        $this->post(route('waba.campaigns.requeue', $campaign->code))->assertRedirect();
        $this->assertSame('UNCONFIRMED', $recipient->refresh()->status);

        // WhatsApp did take it: its status webhook carries our callback data and the message ID
        $this->webhook($account, statuses: [['id' => 'wamid.ZQLATE', 'status' => 'delivered', 'timestamp' => (string) now()->timestamp,
            'recipient_id' => '919876500001', 'biz_opaque_callback_data' => WabaCampaignRecipient::CALLBACK_PREFIX.$recipient->id]])->assertOk();
        $recipient->refresh();
        $this->assertSame(['DELIVERED', 'wamid.ZQLATE'], [$recipient->status, $recipient->wa_message_id]);
        $this->assertSame(1, WabaMessage::query()->where('wa_message_id', 'wamid.ZQLATE')->count());
    }

    public function test_a_connection_that_never_opened_is_retried_and_an_unconfirmed_send_can_be_requeued_after_the_wait(): void
    {
        $account = $this->account();
        $template = $this->template($account);
        $down = true;
        $calls = 0;
        $this->fakeMeta(function () use (&$down, &$calls) {
            $calls++;
            if ($down) {
                throw new ConnectionException('cURL error 7: Failed to connect');
            }

            return Http::response(['messages' => [['id' => 'wamid.ZQRETRY']]]);
        });
        $this->post(route('waba.campaigns.store'), ['name' => 'ZQ Retry', 'account_code' => $account->code, 'template_code' => $template->code,
            'purpose_code' => 'NEW_ENQUIRY', 'contact_source' => 'PASTE', 'contacts_text' => '9876500001, Amit'])->assertRedirect();
        $campaign = WabaCampaign::query()->where('name', 'ZQ Retry')->firstOrFail();
        $campaign->update(['status' => 'RUNNING']);
        $this->assertSame('retry', app(WabaCampaignService::class)->sendNextBatch($campaign->code));
        $this->assertSame('PENDING', WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->value('status'));

        // an UNCONFIRMED row with no report after the wait goes back to the queue on the user's request
        WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->update(['status' => 'UNCONFIRMED']);
        $campaign->update(['status' => 'COMPLETED']);
        $this->travel((int) config('waba.reconcile_minutes') + 1)->minutes();
        $down = false;
        $this->post(route('waba.campaigns.requeue', $campaign->code))->assertRedirect();
        $row = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->firstOrFail();
        $this->assertSame(['SENT', 'wamid.ZQRETRY', 2], [$row->status, $row->wa_message_id, $row->attempts]);
        $this->assertSame(2, $calls);
    }
}
