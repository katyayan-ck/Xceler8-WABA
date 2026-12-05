<?php

declare(strict_types=1);

namespace App\Services\Platform\Comms\Drivers\WhatsApp;

use App\Exceptions\Waba\WabaApiException;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaTemplate;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp vendor driver (DEC-292; moved from App\Services\Waba\JscoretechApiClient): the wa.jscoretech.com WhatsApp API v2 (Postman collection "WhatsApp API v2"), for accounts whose provider is
 * JSCORETECH. Base URL `waba.jscoretech_url`; the account's API key goes in the X-API-Key header. Answers are
 * {"success": true, "data": …} or {"success": false, "error": {"code", "message", "field"}}; a failure is a
 * WabaApiException. Used only through WhatsAppCloudDriver, which picks the provider and applies testing mode.
 *
 * Endpoints: GET /templates, POST /templates, POST /messages/template, POST /messages/text, POST /messages/media,
 * GET /messages/{id}. The API has no template edit / delete, no media store and no incoming-message endpoint.
 */
class JscoretechDriver
{
    /** Template list (GET /templates?status=all, `sync=1` first fetches the latest from WhatsApp). @return list<array<string, mixed>> */
    public function templates(WabaAccount $account, bool $sync = true, ?string $name = null): array
    {
        $data = $this->json(fn () => $this->http($account)->get($this->url('templates'), array_filter([
            'status' => 'all', 'sync' => $sync ? 1 : null, 'name' => $name,
        ])));
        $list = array_is_list($data) ? $data : ($data['templates'] ?? $data['data'] ?? []);

        return array_values(array_filter((array) $list, 'is_array'));
    }

    /**
     * Submit a template for WhatsApp's review (POST /templates). A media header goes as multipart with its sample file
     * (`$samplePath`); list fields are then JSON strings, as the collection says.
     *
     * @return array<string, mixed> the API's data (template id / status when it gives them)
     */
    public function createTemplate(WabaAccount $account, WabaTemplate $template, ?string $samplePath = null): array
    {
        $fields = array_filter([
            'name' => $template->name,
            'category' => $template->category,
            'language' => $template->language,
            'header_type' => $template->header_type ?: 'NONE',
            'header_text' => $template->header_type === 'TEXT' ? $template->header_text : null,
            'body' => $template->body_text,
            'body_examples' => array_values((array) $template->body_examples) ?: null,
            'footer' => $template->footer_text ?: null,
            'buttons' => $template->buttons ? array_map(fn (array $b) => array_filter([
                'type' => $b['type'], 'text' => $b['text'] ?? null, 'url' => $b['url'] ?? null,
                'example' => $b['example'] ?? null, 'phone' => $b['phone_number'] ?? null,
            ]), $template->buttons) : null,
        ], fn ($v) => $v !== null && $v !== '');

        if ($samplePath !== null) {
            foreach (['body_examples', 'buttons'] as $list) {
                if (isset($fields[$list])) {
                    $fields[$list] = json_encode($fields[$list], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            return $this->json(fn () => $this->http($account, json: false)
                ->attach('header_file', (string) file_get_contents($samplePath), basename($samplePath))
                ->post($this->url('templates'), $fields));
        }

        return $this->json(fn () => $this->http($account)->post($this->url('templates'), $fields));
    }

    /**
     * Send a template (POST /messages/template): `parameters` = body values in order, `header_parameter`, `header_url`
     * or an uploaded `header_file`, `button_parameters` by button index. Returns the message ID.
     *
     * @param  array<string, mixed>  $payload  to, template, language, parameters, header_parameter, header_url, button_parameters
     */
    public function sendTemplate(WabaAccount $account, array $payload, ?string $headerFile = null): string
    {
        if ($headerFile !== null) {
            $request = $this->http($account, json: false)->attach('header_file', (string) file_get_contents($headerFile), basename($headerFile));
            // multipart parts: `parameters[]` repeated once per body value, as in the collection
            $form = [];
            foreach ($payload as $key => $value) {
                if ($key === 'parameters') {
                    foreach ((array) $value as $v) {
                        $form[] = ['name' => 'parameters[]', 'contents' => (string) $v];
                    }
                } elseif ($key === 'button_parameters') {
                    foreach ((array) $value as $i => $v) {
                        $form[] = ['name' => 'button_parameters['.$i.']', 'contents' => (string) $v];
                    }
                } else {
                    $form[] = ['name' => $key, 'contents' => (string) $value];
                }
            }

            return $this->messageId($this->json(fn () => $request->post($this->url('messages/template'), $form)));
        }

        return $this->messageId($this->json(fn () => $this->http($account)->post($this->url('messages/template'), $payload)));
    }

    /** Free text inside the 24-hour window (POST /messages/text). Returns the message ID. */
    public function sendText(WabaAccount $account, string $to, string $text): string
    {
        return $this->messageId($this->json(fn () => $this->http($account)->post($this->url('messages/text'), ['to' => $to, 'text' => $text])));
    }

    /** An image / document inside the 24-hour window, uploaded (POST /messages/media, multipart). Returns the message ID. */
    public function sendFile(WabaAccount $account, string $to, string $path, string $fileName, ?string $caption = null): string
    {
        return $this->messageId($this->json(fn () => $this->http($account, json: false)
            ->attach('file', (string) file_get_contents($path), $fileName)
            ->post($this->url('messages/media'), array_filter(['to' => $to, 'caption' => $caption], fn ($v) => $v !== null && $v !== ''))));
    }

    /**
     * A message's status (GET /messages/{id}): processing, queued, sent, delivered, read, failed (see error), opted_out
     * or cancelled.
     *
     * @return array<string, mixed>
     */
    public function status(WabaAccount $account, string $messageId): array
    {
        return $this->json(fn () => $this->http($account)->get($this->url('messages/'.rawurlencode($messageId))));
    }

    private function messageId(array $data): string
    {
        return (string) ($data['messages'][0]['id'] ?? $data['message_id'] ?? $data['id']
            ?? throw new WabaApiException('wa.jscoretech.com accepted the message but returned no message ID.'));
    }

    private function http(WabaAccount $account, bool $json = true): PendingRequest
    {
        if (! $account->tokenReadable()) {
            throw new WabaApiException('The API key of "'.$account->name.'" cannot be read (the app key changed since it was saved). Edit the account in the WABA Master and enter the API key again.');
        }
        $request = Http::timeout((int) config('waba.timeout', 30))->acceptJson()->withHeaders(['X-API-Key' => (string) $account->access_token]);

        return $json ? $request->asJson() : $request;
    }

    private function url(string $path): string
    {
        return rtrim((string) config('waba.jscoretech_url', 'https://wa.jscoretech.com/api/v2'), '/').'/'.ltrim($path, '/');
    }

    /**
     * The `data` of a successful answer (an object, or a list for GET /templates); a WabaApiException otherwise (a
     * timeout is `uncertain`: it may have been sent).
     *
     * @return array<mixed>
     */
    private function json(\Closure $request): array
    {
        try {
            /** @var Response $response */
            $response = $request();
        } catch (ConnectionException $e) {
            $timeout = str_contains($e->getMessage(), 'cURL error 28') || stripos($e->getMessage(), 'timed out') !== false;

            throw new WabaApiException('Could not reach wa.jscoretech.com: '.$e->getMessage(), null, 0, [], uncertain: $timeout, notSent: ! $timeout);
        }
        $body = (array) ($response->json() ?? []);
        if ($response->failed() || ($body['success'] ?? null) !== true) {
            $error = (array) ($body['error'] ?? []);
            $message = (string) ($error['message'] ?? ($response->failed() ? 'wa.jscoretech.com error (HTTP '.$response->status().')' : 'wa.jscoretech.com refused the request.'));
            if (! empty($error['code'])) {
                $message .= ' ['.$error['code'].(empty($error['field']) ? '' : ', field '.$error['field']).']';
            }

            throw new WabaApiException($message, null, $response->status(), $body);
        }

        return (array) ($body['data'] ?? []);
    }
}
