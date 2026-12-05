<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Platform\Comms\ContactService;
use App\Services\Platform\Comms\OutboxService;
use App\Services\Platform\Comms\SmsService;
use App\Services\Platform\Comms\TelephonyService;
use App\Services\Platform\Settings\SettingsService;
use App\Support\ResponseCodes\ApiResponse;
use App\Support\Result;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Inbound comms webhooks (FRS WA-03, EML-07, SMS-08, TEL-03/04). Signed with HMAC-SHA256 of the
 * raw body (header X-Signature, secret `comms.webhook_secret`) and idempotent on `event_id`.
 * Payloads are the platform's normalised shape; a vendor driver maps its own format onto it.
 */
class CommsWebhookController extends Controller
{
    /**
     * Receive one vendor event for a channel; answers in the project format (DEC-098).
     *
     * @OA\Post(
     *     path="/webhooks/comms/{channel}",
     *     operationId="commsWebhook",
     *     tags={"Webhooks"},
     *     summary="Inbound comms event (delivery status, inbound message, call event)",
     *     description="Not under /api/v1: the full URL is {base_url}/api/webhooks/comms/{channel}. No session or token — the raw body is signed with HMAC-SHA256 (header X-Signature, secret comms.webhook_secret). Idempotent on event_id: a repeat answers 200 with data.duplicate = true.",
     *     servers={@OA\Server(url="{base_url}/api", @OA\ServerVariable(serverVariable="base_url", default="http://localhost/xlrm/public"))},
     *
     *     @OA\Parameter(name="channel", in="path", required=true, @OA\Schema(type="string", enum={"email", "sms", "telephony"})),
     *     @OA\Parameter(name="X-Signature", in="header", required=true, @OA\Schema(type="string"), description="hex HMAC-SHA256 of the raw body"),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"event_id"},
     *
     *         @OA\Property(property="event_id", type="string", example="evt_01HZX…"),
     *         @OA\Property(property="type", type="string", example="delivered", description="email: delivered / bounced / complained / opened; sms: status or inbound (WhatsApp: api/waba/webhook, DEC-292); telephony: call events"),
     *         @OA\Property(property="message_id", type="string", description="provider id of the outbox message"),
     *         @OA\Property(property="from", type="string"),
     *         @OA\Property(property="text", type="string")
     *     )),
     *
     *     @OA\Response(response=200, description="Processed (or already received: data.duplicate = true)", @OA\JsonContent(ref="#/components/schemas/ApiEnvelope")),
     *     @OA\Response(response=401, description="BAD_SIGNATURE", @OA\JsonContent(ref="#/components/schemas/ApiError")),
     *     @OA\Response(response=404, description="UNKNOWN_CHANNEL or no matching record", @OA\JsonContent(ref="#/components/schemas/ApiError")),
     *     @OA\Response(response=422, description="EVENT_ID_REQUIRED", @OA\JsonContent(ref="#/components/schemas/ApiError")),
     *     @OA\Response(response=400, description="Business rule (e.g. UNKNOWN_EVENT)", @OA\JsonContent(ref="#/components/schemas/ApiError"))
     * )
     */
    public function handle(Request $request, string $channel): JsonResponse
    {
        $channel = strtoupper($channel);
        if (! in_array($channel, ['EMAIL', 'SMS', 'TELEPHONY'], true)) {
            return ApiResponse::make($request, 'not_found', null, 'Unknown channel.', [ApiResponse::issue('Unknown channel.', 'UNKNOWN_CHANNEL')]);
        }
        if (! $this->signed($request)) {
            return ApiResponse::make($request, 'unauthenticated', null, 'Bad signature.', [ApiResponse::issue('Bad signature.', 'BAD_SIGNATURE')]);
        }
        $event = $request->json()->all();
        $eventId = (string) ($event['event_id'] ?? '');
        if ($eventId === '') {
            return ApiResponse::make($request, 'validation', null, 'event_id is required.', [ApiResponse::issue('event_id is required.', 'EVENT_ID_REQUIRED', 'event_id')]);
        }
        try {
            app(OutboxService::class)->recordWebhook($channel, $eventId, $this->redact($event));   // DEC-177
        } catch (UniqueConstraintViolationException) {
            return ApiResponse::make($request, 'success', ['duplicate' => true], 'Already received.');
        }

        $result = match ($channel) {
            'EMAIL' => $this->email($event),
            'SMS' => $this->sms($event),
            'TELEPHONY' => app(TelephonyService::class)->event($event),
        };
        app(OutboxService::class)->webhookResult($channel, $eventId, $result);

        return $result->ok
            ? ApiResponse::make($request, 'success', $result->data + ['duplicate' => false], $result->message)
            : ApiResponse::make($request, $result->code === 'NOT_FOUND' ? 'not_found' : 'business_rule', null, $result->message, [ApiResponse::issue($result->message, $result->code)]);
    }

    private function email(array $event): Result
    {
        $type = strtolower((string) ($event['type'] ?? ''));
        $status = ['delivered' => 'DELIVERED', 'bounced' => 'BOUNCED', 'complained' => 'BOUNCED', 'opened' => 'READ'][$type] ?? null;
        if ($status === null) {
            return Result::fail('UNKNOWN_EVENT', "Unknown email event {$type}.");
        }
        $outbox = app(OutboxService::class)->markByProviderId('EMAIL', (string) ($event['message_id'] ?? ''), $status, $type === 'delivered' || $type === 'opened' ? null : $type);
        // EML-07: hard bounce / complaint → suppression
        if (in_array($type, ['bounced', 'complained'], true) && ! empty($event['address'])) {
            app(ContactService::class)->suppress('EMAIL', (string) $event['address'], strtoupper($type === 'bounced' ? 'BOUNCE' : 'COMPLAINT'));
        }

        return $outbox ? Result::ok() : Result::ok([], 'No matching outbox row');
    }

    private function sms(array $event): Result
    {
        if (strtolower((string) ($event['type'] ?? '')) === 'inbound') {
            return app(SmsService::class)->inbound((string) ($event['from'] ?? ''), (string) ($event['text'] ?? ''));
        }
        $outbox = app(OutboxService::class)->markByProviderId('SMS', (string) ($event['message_id'] ?? ''), strtoupper((string) ($event['status'] ?? 'DELIVERED')));

        return $outbox ? Result::ok() : Result::ok([], 'No matching outbox row');
    }

    /** HMAC over the raw body; unsigned only while the secret is blank in local / testing. */
    private function signed(Request $request): bool
    {
        $secret = (string) app(SettingsService::class)->get('comms.webhook_secret', '');
        if ($secret === '') {
            return app()->environment(['local', 'testing']);
        }

        return hash_equals(hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Signature'));
    }

    /** Never keep media bytes or OTP-like codes in the webhook log. */
    private function redact(array $event): array
    {
        array_walk_recursive($event, function (&$value, $key) {
            if ($key === 'media_base64') {
                $value = '[media '.strlen((string) $value).' b64 chars]';
            }
        });

        return $event;
    }
}
