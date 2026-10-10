<?php

declare(strict_types=1);

namespace App\Services\Platform\Comms\Drivers;

use App\Models\Comms\CommOutbox;
use App\Models\Utilities\Docs\Document;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * EMAIL through the Laravel mailer (config/mail.php) — the only place in the app allowed to use
 * `Mail::` (FRS §13.6). Attachments are read from Docs; `.ics` invites are attached as text/calendar.
 */
final class LaravelMailDriver implements ChannelDriver
{
    /** The driver's name (`laravel`). */
    public function name(): string
    {
        return 'laravel';
    }

    /**
     * Send one outbox email through Laravel Mail (the configured mailer); returns the delivery outcome for the outbox row.
     */
    public function send(CommOutbox $outbox, array $payload): array
    {
        try {
            $sent = Mail::mailer($this->mailer())->html((string) ($payload['html'] ?? nl2br(e((string) ($payload['text'] ?? '')))), function (Message $m) use ($payload, $outbox) {
                [$fromAddress, $fromName] = $payload['from'];
                $m->from($fromAddress, $fromName);
                $m->to($payload['to']);
                if (! empty($payload['cc'])) {
                    $m->cc($payload['cc']);
                }
                if (! empty($payload['bcc'])) {
                    $m->bcc($payload['bcc']);
                }
                if (! empty($payload['reply_to'])) {
                    $m->replyTo($payload['reply_to']);
                }
                $m->subject((string) ($payload['subject'] ?? ''));
                foreach ((array) ($payload['attachments'] ?? []) as $attachment) {
                    if (isset($attachment['ics'])) {
                        $m->attachData((string) $attachment['ics'], $attachment['as'] ?? 'invite.ics', ['mime' => 'text/calendar; charset=UTF-8; method=REQUEST']);

                        continue;
                    }
                    $media = Document::query()->find($attachment['doc_id'] ?? 0)?->media()->first();
                    if ($media && is_file($media->getPath())) {
                        $m->attach($media->getPath(), ['as' => $attachment['as'] ?? $media->file_name, 'mime' => $media->mime_type]);
                    }
                }
                $headers = $m->getSymfonyMessage()->getHeaders();
                $headers->addTextHeader('X-Outbox-Id', (string) $outbox->id);
                foreach ((array) ($payload['headers'] ?? []) as $name => $value) {
                    $headers->addTextHeader((string) $name, (string) $value);
                }
            });

            return ['ok' => true, 'provider_message_id' => $sent?->getMessageId(), 'delivered' => false];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 450), 'retryable' => true];
        }
    }

    /**
     * The mailer to send with (DEC-091): when Settings → Communication → Mail server has a host, an SMTP mailer built from
     * `mail.smtp.*` (password stored encrypted) at send time, so a change applies to the next mail; else the configured
     * default (.env).
     */
    private function mailer(): string
    {
        $host = trim((string) setting('mail.smtp.host', ''));
        if ($host === '') {
            return (string) config('mail.default');
        }
        config(['mail.mailers.settings_smtp' => [
            'transport' => 'smtp',
            'scheme' => setting('mail.smtp.encryption', 'tls') === 'ssl' ? 'smtps' : 'smtp',
            'host' => $host,
            'port' => (int) setting('mail.smtp.port', 587),
            'username' => (string) setting('mail.smtp.username', '') ?: null,
            'password' => (string) setting('mail.smtp.password', '') ?: null,
            'timeout' => 30,
        ]]);
        Mail::purge('settings_smtp');   // rebuild with the current values

        return 'settings_smtp';
    }

    /** Whether the driver supports a capability (attachments, ics). */
    public function supports(string $capability): bool
    {
        return in_array($capability, ['attachments', 'ics'], true);
    }
}
