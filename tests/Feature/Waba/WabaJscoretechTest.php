<?php

declare(strict_types=1);

namespace Tests\Feature\Waba;

use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use App\Models\Waba\WabaTemplate;
use App\Services\Platform\Comms\ContactService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 22-11-2026: accounts with the JSCORETECH provider use the wa.jscoretech.com API v2 (Postman "WhatsApp API v2"):
 * X-API-Key, GET / POST /templates, POST /messages/template | text | media, GET /messages/{id}; {"success", "data"} answers.
 * The API is faked: nothing leaves the test.
 */
class WabaJscoretechTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    private const BASE = 'https://wa.jscoretech.com/api/v2/';

    /** @var array<string, array<string, mixed>> status answers by message ID */
    private array $statuses = [];

    private int $sent = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['waba.mode' => 'live', 'waba.jscoretech_url' => 'https://wa.jscoretech.com/api/v2']);
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAs($this->superadmin(), 'backpack');
        Http::preventStrayRequests();
        Http::fake(function (Request $r) {
            $path = substr($r->url(), strlen(self::BASE));
            $path = strtok($path, '?');
            if ($r->header('X-API-Key') !== ['jsc-key-123456']) {
                return Http::response(['success' => false, 'error' => ['code' => 'unauthorized', 'message' => 'Invalid API key']], 401);
            }
            if ($r->method() === 'GET' && $path === 'templates') {
                return Http::response(['success' => true, 'data' => [
                    ['id' => 'T1', 'name' => 'zq_flat', 'language' => 'en', 'category' => 'UTILITY', 'status' => 'APPROVED',
                        'header_type' => 'TEXT', 'header_text' => 'Order update', 'body' => 'Hi {{1}}, order {{2}} shipped.', 'body_examples' => ['Ravi', 'ORD-1'],
                        'footer' => 'Reply STOP', 'buttons' => [['type' => 'URL', 'text' => 'Track', 'url' => 'https://example.com/t/{{1}}', 'index' => 0]], 'can_send' => true],
                    ['id' => 'T2', 'name' => 'zq_meta_shape', 'language' => 'hi', 'category' => 'MARKETING', 'status' => 'REJECTED', 'rejected_reason' => 'PROMOTIONAL',
                        'components' => [['type' => 'HEADER', 'format' => 'IMAGE'], ['type' => 'BODY', 'text' => 'Offer for {{1}}']]],
                ]]);
            }
            if ($r->method() === 'POST' && $path === 'templates') {
                return Http::response(['success' => true, 'data' => ['id' => 'NEWTPL1', 'status' => 'PENDING']]);
            }
            if ($r->method() === 'POST' && str_starts_with($path, 'messages/')) {
                if (str_contains(json_encode($r->data()) ?: '', 'WINDOWCLOSED')) {
                    return Http::response(['success' => false, 'error' => ['code' => 'window_closed', 'message' => 'Send a template']], 422);
                }

                return Http::response(['success' => true, 'data' => ['messages' => [['id' => 'jsc.'.(++$this->sent)]]]]);
            }
            if ($r->method() === 'GET' && str_starts_with($path, 'messages/')) {
                return Http::response(['success' => true, 'data' => $this->statuses[substr($path, 9)] ?? ['status' => 'queued']]);
            }

            return Http::response(['success' => false, 'error' => ['code' => 'not_found', 'message' => 'unexpected '.$path]], 404);
        });
    }

    private function jscAccount(): WabaAccount
    {
        return $this->account(['provider' => 'JSCORETECH', 'phone_number_id' => '', 'waba_id' => '', 'access_token' => 'jsc-key-123456']);
    }

    /** @return list<Request> */
    private function calls(string $method, string $path): array
    {
        return Http::recorded(fn (Request $r) => $r->method() === $method && str_starts_with(strtok(substr($r->url(), strlen(self::BASE)), '?'), $path))
            ->map(fn ($pair) => $pair[0])->values()->all();
    }

    public function test_waba_master_saves_a_jscoretech_account_with_only_the_api_key_and_verifies_it(): void
    {
        $this->post(route('waba.accounts.store'), ['provider' => 'JSCORETECH', 'name' => 'ZQ JSC', 'display_phone' => '+91 90000 11111', 'access_token' => 'jsc-key-123456'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $account = WabaAccount::query()->where('name', 'ZQ JSC')->firstOrFail();
        $this->assertSame(['JSCORETECH', ''], [$account->provider, $account->phone_number_id]);
        $this->post(route('waba.accounts.verify', $account->code))->assertRedirect();
        $this->assertNotNull($account->refresh()->last_verified_at);
        $this->assertStringContainsString('2 template(s)', (string) $account->verified_name);

        // Meta still needs its IDs
        $this->post(route('waba.accounts.store'), ['provider' => 'META', 'name' => 'ZQ Meta', 'display_phone' => '+91 90000 22222', 'access_token' => str_repeat('x', 30)])
            ->assertSessionHasErrors(['phone_number_id', 'waba_id']);
        $this->get(route('waba.accounts.index'))->assertOk()->assertSee('JS Coretech');
    }

    public function test_templates_are_listed_from_and_created_at_jscoretech(): void
    {
        $account = $this->jscAccount();
        $this->post(route('waba.templates.sync'), ['account_code' => $account->code])->assertRedirect();
        $this->assertEquals(['sync' => '1', 'status' => 'all'], array_intersect_key($this->query($this->calls('GET', 'templates')[0]), ['sync' => 1, 'status' => 1]));
        $flat = WabaTemplate::query()->where('account_code', $account->code)->where('name', 'zq_flat')->firstOrFail();
        $this->assertSame(['APPROVED', 'UTILITY', 'TEXT', 'Order update', 'Hi {{1}}, order {{2}} shipped.', 'Reply STOP', 'T1'],
            [$flat->status, $flat->category, $flat->header_type, $flat->header_text, $flat->body_text, $flat->footer_text, $flat->meta_template_id]);
        $this->assertSame('URL', $flat->buttons[0]['type']);
        $meta = WabaTemplate::query()->where('account_code', $account->code)->where('name', 'zq_meta_shape')->firstOrFail();
        $this->assertSame(['REJECTED', 'IMAGE', 'Offer for {{1}}', 'PROMOTIONAL'], [$meta->status, $meta->header_type, $meta->body_text, $meta->rejection_reason]);

        // create: JSON with the collection's field names
        $draft = $this->templateRow($account, ['name' => 'zq_new', 'language' => 'en', 'category' => 'UTILITY', 'header_type' => 'TEXT',
            'header_text' => 'Hello', 'body_text' => 'Hi {{1}}', 'body_examples' => ['Ravi'], 'footer_text' => 'Bye', 'status' => 'DRAFT',
            'buttons' => [['type' => 'PHONE_NUMBER', 'text' => 'Call', 'phone_number' => '+919800000000']]]);
        $this->post(route('waba.templates.submit', $draft->code))->assertRedirect();
        $body = $this->calls('POST', 'templates')[0]->data();
        $this->assertSame(['zq_new', 'UTILITY', 'en', 'TEXT', 'Hello', 'Hi {{1}}', ['Ravi'], 'Bye'],
            [$body['name'], $body['category'], $body['language'], $body['header_type'], $body['header_text'], $body['body'], $body['body_examples'], $body['footer']]);
        $this->assertSame([['type' => 'PHONE_NUMBER', 'text' => 'Call', 'phone' => '+919800000000']], $body['buttons']);
        $this->assertSame(['PENDING', 'NEWTPL1'], [$draft->refresh()->status, $draft->meta_template_id]);

        // image header: multipart with the sample as header_file, lists as JSON strings
        Storage::disk('public')->put('waba/zq.jpg', UploadedFile::fake()->image('zq.jpg')->getContent());
        $image = $this->templateRow($account, ['name' => 'zq_img', 'language' => 'en', 'category' => 'MARKETING', 'header_type' => 'IMAGE',
            'header_media_path' => 'waba/zq.jpg', 'body_text' => 'Offer {{1}}', 'body_examples' => ['Ravi'], 'status' => 'DRAFT']);
        $this->post(route('waba.templates.submit', $image->code))->assertRedirect();
        $multipart = $this->calls('POST', 'templates')[1];
        $this->assertTrue($multipart->isMultipart());
        $parts = collect($multipart->data())->keyBy('name');
        $this->assertSame(['IMAGE', '["Ravi"]'], [$parts['header_type']['contents'], $parts['body_examples']['contents']]);
        $this->assertTrue($parts->has('header_file'));

        // no delete endpoint at wa.jscoretech.com: deleted here only, no call
        $this->delete(route('waba.templates.destroy', $flat->code))->assertRedirect();
        $this->assertSoftDeleted($flat);
        $this->assertSame([], $this->calls('DELETE', 'templates'));
    }

    public function test_campaign_inbox_and_files_send_through_jscoretech_and_statuses_are_polled(): void
    {
        $account = $this->jscAccount();
        $template = $this->template($account, ['body_text' => 'Hello {{1}}, offer live.']);
        $campaign = $this->sentCampaign($account, $template, "9876500001, Amit\n9876500002, Neha");

        $sends = $this->calls('POST', 'messages/template');
        $this->assertCount(2, $sends);
        $this->assertSame(['919876500001', $template->name, 'en', ['Amit']], [$sends[0]['to'], $sends[0]['template'], $sends[0]['language'], $sends[0]['parameters']]);
        $this->assertSame(2, WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('status', 'SENT')->whereNotNull('wa_message_id')->count());

        // inbox: text and an uploaded document inside the window
        $conversation = WabaConversation::query()->where('account_code', $account->code)->where('phone', '919876500001')->firstOrFail();
        $conversation->update(['last_inbound_at' => now()]);
        $this->post(route('waba.inbox.reply', $conversation->code), ['text' => 'Hi there'])->assertSessionHasNoErrors();
        $this->post(route('waba.inbox.attach', $conversation->code), ['file' => UploadedFile::fake()->create('quote.pdf', 50, 'application/pdf'), 'caption' => 'Quote'])->assertSessionHasNoErrors();
        $this->assertSame(['919876500001', 'Hi there'], [$this->calls('POST', 'messages/text')[0]['to'], $this->calls('POST', 'messages/text')[0]['text']]);
        $media = $this->calls('POST', 'messages/media')[0];
        $this->assertTrue($media->isMultipart());
        $this->assertSame(['919876500001', 'Quote', 'quote.pdf'], [collect($media->data())->firstWhere('name', 'to')['contents'],
            collect($media->data())->firstWhere('name', 'caption')['contents'], collect($media->data())->firstWhere('name', 'file')['filename']]);
        $sentFile = WabaMessage::query()->where('conversation_code', $conversation->code)->where('type', 'document')->firstOrFail();
        $this->assertStringStartsWith('local:', $sentFile->media_id);
        $this->get(route('waba.inbox.media', $sentFile->id))->assertOk();   // the sent file opens from the local copy

        // an API error comes back as the reason
        $this->post(route('waba.inbox.reply', $conversation->code), ['text' => 'WINDOWCLOSED'])->assertRedirect();
        $this->assertStringContainsString('window_closed', (string) session('alert_messages.error.0', json_encode(session()->all())));

        // DEC-319: the record pages' chat window posts as JSON — sent = ok, refused = 502 with the reason
        $this->postJson(route('waba.inbox.reply', $conversation->code), ['text' => 'From the window'])->assertOk()->assertJson(['ok' => true]);
        $this->postJson(route('waba.inbox.reply', $conversation->code), ['text' => 'WINDOWCLOSED'])->assertStatus(502)->assertJsonPath('message', fn (string $m) => str_contains($m, 'window_closed'));

        // statuses: GET /messages/{id}
        $ids = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->orderBy('phone')->pluck('wa_message_id', 'phone');
        $this->statuses = [$ids['919876500001'] => ['status' => 'read'], $ids['919876500002'] => ['status' => 'opted_out']];
        $this->artisan('waba:sync-statuses')->assertSuccessful();
        $rows = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->pluck('status', 'phone');
        $this->assertSame(['READ', 'FAILED'], [$rows['919876500001'], $rows['919876500002']]);
        $this->assertSame('READ', WabaMessage::query()->where('wa_message_id', $ids['919876500001'])->value('status'));
        $this->assertTrue(app(ContactService::class)->suppressed('WHATSAPP', '+919876500002'), 'opted out → opt-out list');
        $this->assertSame(1, WabaCampaign::query()->where('code', $campaign->code)->firstOrFail()->read_count);
    }

    public function test_media_header_templates_upload_the_file_with_each_send_and_testing_mode_redirects(): void
    {
        config(['waba.mode' => 'testing', 'waba.test_number' => '9829000001']);
        $account = $this->jscAccount();
        $template = $this->template($account, ['header_type' => 'DOCUMENT', 'body_text' => 'Your quote {{1}}']);
        $conversation = $this->conversationRow($account, ['phone' => '919876500003']);

        $this->post(route('waba.inbox.template', $conversation->code), ['template_code' => $template->code, 'values' => ['body:1' => 'Q-7'],
            'header_file' => UploadedFile::fake()->create('quote.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
        $send = $this->calls('POST', 'messages/template')[0];
        $this->assertTrue($send->isMultipart());
        $parts = collect($send->data());
        $this->assertSame('919829000001', $parts->firstWhere('name', 'to')['contents'], 'testing mode: the test number');
        $this->assertSame(['Q-7'], $parts->where('name', 'parameters[]')->pluck('contents')->values()->all());
        $this->assertNotNull($parts->firstWhere('name', 'header_file'));
    }

    /** @return array<string, string> */
    private function query(Request $r): array
    {
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

        return $q;
    }
}
