<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Waba;

use App\Http\Controllers\Controller;
use App\Jobs\Waba\WabaLinkEnquiryJob;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaCampaign;
use App\Services\Waba\WabaCampaignService;
use App\Services\Waba\WabaInboxService;
use App\Services\Waba\WabaTemplateService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Meta's WhatsApp webhook for the WABA module: `GET /api/waba/webhook` (subscription check) and `POST` (events).
 * Handles message delivery statuses (campaign recipients and inbox messages), inbound messages (stored in the inbox),
 * template approval / rejection; STOP replies opt out through WabaInboxService (DEC-292). Each new incoming message queues WabaLinkEnquiryJob, which
 * opens or links the customer's enquiry. Messages are matched to the account by the receiving phone number ID only.
 * When the account (or WABA_APP_SECRET) has an app secret, the X-Hub-Signature-256 header must match; with
 * WABA_WEBHOOK_REQUIRE_SIGNATURE=true an unsigned callback is always refused.
 */
class WabaWebhookController extends Controller
{
    /** Inject `WabaCampaignService`, `WabaTemplateService` and `WabaInboxService`. */
    public function __construct(
        private readonly WabaCampaignService $campaigns,
        private readonly WabaTemplateService $templates,
        private readonly WabaInboxService $inbox,
    ) {}

    /**
     * Meta's subscription check: echo hub.challenge when hub.verify_token matches an account's (or the global) token.
     *
     * @OA\Get(
     *     path="/waba/webhook",
     *     operationId="wabaWebhookVerify",
     *     tags={"Webhooks"},
     *     summary="WhatsApp (Meta) webhook subscription check",
     *     description="Not under /api/v1: the full URL is {base_url}/api/waba/webhook (DEC-291 / DEC-292 — the only WhatsApp webhook). Answers the plain hub.challenge text when hub.mode = subscribe and hub.verify_token matches WABA_WEBHOOK_VERIFY_TOKEN or an account's token.",
     *     servers={@OA\Server(url="{base_url}/api", @OA\ServerVariable(serverVariable="base_url", default="http://localhost/xlrm/public"))},
     *
     *     @OA\Parameter(name="hub.mode", in="query", required=true, @OA\Schema(type="string", example="subscribe")),
     *     @OA\Parameter(name="hub.verify_token", in="query", required=true, @OA\Schema(type="string")),
     *     @OA\Parameter(name="hub.challenge", in="query", required=true, @OA\Schema(type="string")),
     *
     *     @OA\Response(response=200, description="The challenge, as text/plain"),
     *     @OA\Response(response=403, description="Wrong mode or unknown verify token (text/plain)")
     * )
     */
    public function verify(Request $request): Response
    {
        $token = (string) $request->query('hub_verify_token', $request->query('hub.verify_token', ''));
        $challenge = (string) $request->query('hub_challenge', $request->query('hub.challenge', ''));
        $mode = (string) $request->query('hub_mode', $request->query('hub.mode', ''));

        $known = $token !== '' && (
            hash_equals((string) config('waba.webhook_verify_token'), $token)
            || WabaAccount::query()->where('webhook_verify_token', $token)->exists()
        );
        if ($mode !== 'subscribe' || ! $known) {
            return response('Forbidden', 403);
        }

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    /**
     * Events: always answer 200 quickly (Meta retries otherwise); a bad signature is refused with 401.
     *
     * @OA\Post(
     *     path="/waba/webhook",
     *     operationId="wabaWebhook",
     *     tags={"Webhooks"},
     *     summary="WhatsApp (Meta) webhook events: inbound messages, delivery statuses, template decisions",
     *     description="Not under /api/v1: {base_url}/api/waba/webhook. Body = Meta's whatsapp_business_account payload. Signed with X-Hub-Signature-256 (sha256 HMAC of the raw body with the receiving account's app secret) when the account has one. Inbound messages are stored once per account + message id and linked to the customer's enquiry (queued); STOP / UNSUBSCRIBE opts the number out; statuses update campaign contacts, inbox messages and the outbox row of facade sends.",
     *     servers={@OA\Server(url="{base_url}/api", @OA\ServerVariable(serverVariable="base_url", default="http://localhost/xlrm/public"))},
     *
     *     @OA\Parameter(name="X-Hub-Signature-256", in="header", required=false, @OA\Schema(type="string"), description="sha256=<hex HMAC>"),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *
     *         @OA\Property(property="object", type="string", example="whatsapp_business_account"),
     *         @OA\Property(property="entry", type="array", @OA\Items(type="object"))
     *     )),
     *
     *     @OA\Response(response=200, description="Received (text/plain EVENT_RECEIVED)"),
     *     @OA\Response(response=401, description="Invalid signature (text/plain)")
     * )
     */
    public function handle(Request $request): Response
    {
        $payload = (array) $request->json()->all();
        if (! $this->signatureOk($request, $payload)) {
            return response('Invalid signature', 401);
        }

        $touched = [];
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = (array) ($change['value'] ?? []);
                try {
                    match ($change['field'] ?? null) {
                        'messages' => $this->messages($value, $touched),
                        'message_template_status_update' => $this->templates->applyStatusUpdate(
                            (string) ($value['message_template_id'] ?? ''), (string) ($value['event'] ?? ''), $value['reason'] ?? null),
                        default => null,
                    };
                } catch (\Throwable $e) {
                    Log::warning('WABA webhook event failed: '.$e->getMessage(), ['field' => $change['field'] ?? null]);
                }
            }
        }
        foreach (array_keys($touched) as $campaignCode) {
            if ($campaign = WabaCampaign::query()->where('code', $campaignCode)->first()) {
                $this->campaigns->refreshCounts($campaign);
            }
        }

        return response('OK', 200);
    }

    /**
     * Delivery statuses of our messages and inbound messages (STOP / opt-out is handled by WabaInboxService, DEC-292).
     *
     * @param  array<string, mixed>  $value
     * @param  array<string, true>  $touched  campaign codes (DEC-291)
     */
    private function messages(array $value, array &$touched): void
    {
        foreach ((array) ($value['statuses'] ?? []) as $status) {
            if ($campaignCode = $this->campaigns->applyStatus((array) $status)) {
                $touched[$campaignCode] = true;
            }
            $this->inbox->applyStatus((array) $status);
        }
        // inbox: the receiving account is the one with this phone number ID
        $account = WabaAccount::query()->where('phone_number_id', (string) ($value['metadata']['phone_number_id'] ?? ''))->first();
        $names = collect((array) ($value['contacts'] ?? []))->mapWithKeys(fn ($c) => [(string) ($c['wa_id'] ?? '') => $c['profile']['name'] ?? null]);
        foreach ((array) ($value['messages'] ?? []) as $message) {
            if ($account) {
                $stored = $this->inbox->recordInbound($account, (array) $message, $names[(string) ($message['from'] ?? '')] ?? null);
                if ($stored) {   // null = already stored (webhook retry): nothing more to do
                    WabaLinkEnquiryJob::dispatch($stored->conversation_code, $stored->id)->afterCommit();
                }
            }
        }
    }

    /** X-Hub-Signature-256 = sha256 HMAC of the raw body with the app secret of the receiving account (when it has one). */
    private function signatureOk(Request $request, array $payload): bool
    {
        $phoneNumberId = (string) ($payload['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] ?? '');
        $wabaId = (string) ($payload['entry'][0]['id'] ?? '');
        $account = WabaAccount::query()
            ->where(fn ($q) => $q->where('phone_number_id', $phoneNumberId)->orWhere('waba_id', $wabaId))
            ->first();
        $secret = rescue(fn () => $account?->app_secret, null, false) ?: config('waba.app_secret');   // unreadable after an APP_KEY change
        if (! $secret) {
            return ! config('waba.require_signature');
        }
        $header = (string) $request->header('X-Hub-Signature-256', '');

        return hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $header);
    }
}
