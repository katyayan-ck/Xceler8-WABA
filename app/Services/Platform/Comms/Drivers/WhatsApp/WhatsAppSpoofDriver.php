<?php

declare(strict_types=1);

namespace App\Services\Platform\Comms\Drivers\WhatsApp;

use App\Models\Comms\CommOutbox;
use App\Services\Platform\Comms\Drivers\ChannelDriver;
use App\Services\Platform\Comms\Drivers\SandboxDriver;

/**
 * WhatsApp spoof (DEC-293, owner 25-11 "till then make a spoof service"): a WhatsApp message that cannot go out for real
 * yet — no active WABA account, or its template is not approved by Meta (e.g. `notify_generic`) — or every message while
 * Settings `whatsapp.spoof` = `on`. Nothing reaches a provider or the customer: the rendered message is recorded in the
 * Comms sandbox (Utilities → Comms → Sandbox, channel WHATSAPP) and the log, and reported delivered.
 * Used only by `WhatsAppService::send()`; switch `whatsapp.spoof` to `off` once the real templates are approved.
 */
final class WhatsAppSpoofDriver implements ChannelDriver
{
    /** The driver name stored on the outbox row. */
    public const NAME = 'spoof';

    /** The driver's name (`spoof`). */
    public function name(): string
    {
        return self::NAME;
    }

    /**
     * Record the message in the sandbox instead of sending it.
     *
     * @param  array<string, mixed>  $payload  {to, account, template, values, text, rendered, spoof_reason}
     * @return array{ok: bool, provider_message_id?: ?string, delivered?: bool, units?: ?int, error?: ?string, retryable?: bool}
     */
    public function send(CommOutbox $outbox, array $payload): array
    {
        $result = (new SandboxDriver('WHATSAPP'))->send($outbox, $payload + ['spoofed' => true]);

        return ['provider_message_id' => 'spoof-'.substr((string) ($result['provider_message_id'] ?? ''), 4)] + $result;
    }

    /** The spoof supports no extra capabilities. */
    public function supports(string $capability): bool
    {
        return false;
    }
}
