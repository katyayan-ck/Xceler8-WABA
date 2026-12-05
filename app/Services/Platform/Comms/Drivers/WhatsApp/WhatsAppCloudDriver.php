<?php

declare(strict_types=1);

namespace App\Services\Platform\Comms\Drivers\WhatsApp;

use App\Exceptions\Waba\WabaApiException;
use App\Models\Waba\WabaAccount;
use App\Services\Waba\WabaContactParser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * WhatsApp vendor driver (DEC-292: with JscoretechDriver the only code that talks to a WhatsApp provider; moved from
 * App\Services\Waba\WabaCloudApiClient): the WhatsApp Cloud API (Graph API) with one account's API key.
 * Every failure is a WabaApiException carrying Meta's error code and message.
 *
 * WABA_MODE: in `testing` (the default) every message goes to WABA_TEST_NUMBER instead of the customer, and nothing is
 * sent while that number is missing; only `live` sends to customers. All sends pass through deliverTo().
 *
 * Provider per account: META = Meta's Cloud API (this class); JSCORETECH = wa.jscoretech.com API v2
 * (JscoretechDriver), chosen inside each method, so the services above never change. With JSCORETECH, uploaded
 * media stays on the local disk under a `local:` ID (that API takes the file with each send).
 */
class WhatsAppCloudDriver
{
    /** Prefix of a media ID that is a file on the local disk (JSCORETECH accounts). */
    public const LOCAL_MEDIA = 'local:';

    /** Inject `JscoretechDriver`. */
    public function __construct(private readonly JscoretechDriver $jscoretech) {}

    /** The wa.jscoretech.com client (template list / create, message status). */
    public function jscoretech(): JscoretechDriver
    {
        return $this->jscoretech;
    }

    /** True unless WABA_MODE=live. */
    public static function testing(): bool
    {
        return config('waba.mode') !== 'live';
    }

    /** The test number (digits with country code), or null when it is missing or invalid. */
    public static function testNumber(): ?string
    {
        $raw = trim((string) config('waba.test_number'));

        return $raw === '' ? null : app(WabaContactParser::class)->normalisePhone($raw);
    }

    /** Why nothing can be sent right now (testing mode without a valid test number), or null. */
    public static function blockedReason(): ?string
    {
        return self::testing() && self::testNumber() === null
            ? 'WhatsApp is in testing mode (WABA_MODE=testing) but WABA_TEST_NUMBER is missing or invalid in .env: nothing is sent.'
            : null;
    }

    /** The number a message to `$to` really goes to: the customer when live, the test number when testing. */
    public function deliverTo(string $to): string
    {
        if (! self::testing()) {
            return $to;
        }

        return self::testNumber() ?? throw new WabaApiException((string) self::blockedReason(), notSent: false);
    }

    /**
     * The phone number's profile: proves the phone number ID + API key work.
     *
     * @return array{display_phone_number?: string, verified_name?: string, quality_rating?: string, id?: string}
     */
    public function phoneNumber(WabaAccount $account): array
    {
        if ($account->usesJscoretech()) {
            // no profile endpoint: listing the templates proves the API key works
            $count = count($this->jscoretech->templates($account, sync: false));

            return ['verified_name' => $account->name.' (wa.jscoretech.com, '.$count.' template(s))'];
        }

        return $this->json(fn () => $this->http($account)->get($this->url($account, $account->phone_number_id), [
            'fields' => 'display_phone_number,verified_name,quality_rating,code_verification_status',
        ]));
    }

    /**
     * Create a template on the WABA. Returns {id, status, category}.
     *
     * @param  array<string, mixed>  $payload  {name, language, category, components, parameter_format?}
     * @return array<string, mixed>
     */
    public function createTemplate(WabaAccount $account, array $payload): array
    {
        $this->metaOnly($account);

        return $this->json(fn () => $this->http($account)->post($this->url($account, $account->waba_id.'/message_templates'), $payload));
    }

    /**
     * Edit an existing template (a rejected one, or an approved one within Meta's limits). Returns {success}.
     *
     * @param  array<string, mixed>  $payload  {components, category?}
     * @return array<string, mixed>
     */
    public function editTemplate(WabaAccount $account, string $templateId, array $payload): array
    {
        $this->metaOnly($account);

        return $this->json(fn () => $this->http($account)->post($this->url($account, $templateId), $payload));
    }

    /**
     * Every template of the WABA (follows the paging cursor).
     *
     * @return list<array<string, mixed>>
     */
    public function templates(WabaAccount $account): array
    {
        $this->metaOnly($account);
        $out = [];
        $url = $this->url($account, $account->waba_id.'/message_templates');
        $query = ['limit' => 100, 'fields' => 'id,name,language,status,category,components,rejected_reason,parameter_format'];
        for ($page = 0; $url && $page < 50; $page++) {
            $body = $this->json(fn () => $this->http($account)->get($url, $query));
            array_push($out, ...array_values((array) ($body['data'] ?? [])));
            $url = $body['paging']['next'] ?? null;
            $query = [];   // the next URL already carries the query
        }

        return $out;
    }

    /** Delete a template by name (every language of it, Meta's rule); with the ID only that language. */
    public function deleteTemplate(WabaAccount $account, string $name, ?string $templateId = null): void
    {
        $this->metaOnly($account);
        $query = http_build_query(array_filter(['name' => $name, 'hsm_id' => $templateId]));
        $this->json(fn () => $this->http($account)->delete($this->url($account, $account->waba_id.'/message_templates').'?'.$query));
    }

    /**
     * Upload a sample file with the Resumable Upload API; returns the handle a media-header template needs as example.
     * Needs the Meta app ID (the account's, else WABA_APP_ID).
     */
    public function uploadTemplateSample(WabaAccount $account, string $path, string $mime): string
    {
        $this->metaOnly($account);
        $appId = (string) ($account->app_id ?: config('waba.app_id'));
        if ($appId === '') {
            throw new WabaApiException('Set WABA_APP_ID (the Meta App ID) in .env to create templates with an image, video or document header.');
        }
        $session = $this->json(fn () => $this->http($account)->post($this->url($account, $appId.'/uploads').'?'.http_build_query([
            'file_name' => basename($path), 'file_length' => filesize($path), 'file_type' => $mime,
        ])));
        $sessionId = (string) ($session['id'] ?? '');
        if ($sessionId === '') {
            throw new WabaApiException('Meta did not open an upload session.');
        }
        $upload = $this->json(fn () => Http::timeout((int) config('waba.timeout', 30) * 4)
            ->withHeaders(['Authorization' => 'OAuth '.$this->token($account), 'file_offset' => '0'])
            ->withBody((string) file_get_contents($path), $mime)
            ->post($this->url($account, $sessionId)));

        return (string) ($upload['h'] ?? throw new WabaApiException('Meta did not return an upload handle.'));
    }

    /** Upload a file to the phone number's media store (for campaign headers); returns the media ID (valid 30 days). */
    public function uploadMedia(WabaAccount $account, string $path, string $mime, string $fileName): string
    {
        if ($account->usesJscoretech()) {
            return $this->storeLocal($path, $fileName);
        }
        $body = $this->json(fn () => Http::timeout((int) config('waba.timeout', 30) * 4)
            ->withToken($this->token($account))
            ->attach('file', (string) file_get_contents($path), $fileName, ['Content-Type' => $mime])
            ->post($this->url($account, $account->phone_number_id.'/media'), ['messaging_product' => 'whatsapp', 'type' => $mime]));

        return (string) ($body['id'] ?? throw new WabaApiException('Meta did not return a media ID.'));
    }

    /**
     * Send a template message. Returns the WhatsApp message ID (wamid…).
     *
     * `$callbackData` goes out as `biz_opaque_callback_data` (max 512 characters); Meta echoes it in the status webhooks,
     * which lets a send whose answer was lost (timeout) be reconciled before anything is sent again.
     *
     * @param  list<array<string, mixed>>  $components
     */
    public function sendTemplate(WabaAccount $account, string $to, string $template, string $language, array $components, ?string $callbackData = null): string
    {
        $payload = array_filter([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->deliverTo($to),
            'type' => 'template',
            'template' => array_filter(['name' => $template, 'language' => ['code' => $language], 'components' => $components ?: null]),
            'biz_opaque_callback_data' => $callbackData !== null ? mb_substr($callbackData, 0, 512) : null,
        ]);
        if ($account->usesJscoretech()) {
            [$fields, $headerFile] = $this->jscoretechTemplate($payload['to'], $template, $language, $components);

            return $this->jscoretech->sendTemplate($account, $fields, $headerFile);
        }
        $body = $this->json(fn () => $this->http($account)->post($this->url($account, $account->phone_number_id.'/messages'), $payload));

        return (string) ($body['messages'][0]['id'] ?? throw new WabaApiException('Meta accepted the message but returned no message ID.'));
    }

    /** Send a free-form text (only inside the 24-hour customer-service window). Returns the WhatsApp message ID. */
    public function sendText(WabaAccount $account, string $to, string $text): string
    {
        if ($account->usesJscoretech()) {
            return $this->jscoretech->sendText($account, $this->deliverTo($to), $text);
        }
        $body = $this->json(fn () => $this->http($account)->post($this->url($account, $account->phone_number_id.'/messages'), [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $this->deliverTo($to), 'type' => 'text',
            'text' => ['preview_url' => true, 'body' => $text],
        ]));

        return (string) ($body['messages'][0]['id'] ?? throw new WabaApiException('Meta accepted the message but returned no message ID.'));
    }

    /**
     * Send an image or a document already uploaded with uploadMedia() (only inside the 24-hour customer-service window).
     * Returns the WhatsApp message ID.
     */
    public function sendMedia(WabaAccount $account, string $to, string $type, string $mediaId, ?string $caption = null, ?string $fileName = null): string
    {
        if (! in_array($type, ['image', 'document'], true)) {
            throw new WabaApiException('Only images and documents can be sent from here.');
        }
        if ($account->usesJscoretech()) {
            return $this->jscoretech->sendFile($account, $this->deliverTo($to), $this->localPath($mediaId), $fileName ?: basename($this->localPath($mediaId)), $caption);
        }
        $media = array_filter(['id' => $mediaId, 'caption' => $caption !== null && trim($caption) !== '' ? mb_substr(trim($caption), 0, 1024) : null,
            'filename' => $type === 'document' ? $fileName : null]);
        $body = $this->json(fn () => $this->http($account)->post($this->url($account, $account->phone_number_id.'/messages'), [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $this->deliverTo($to), 'type' => $type, $type => $media,
        ]));

        return (string) ($body['messages'][0]['id'] ?? throw new WabaApiException('Meta accepted the message but returned no message ID.'));
    }

    /**
     * Download a received media file: Meta's short-lived URL for the media ID, then the bytes (same API key).
     *
     * @return array{content: string, mime: string}
     */
    public function downloadMedia(WabaAccount $account, string $mediaId): array
    {
        if (str_starts_with($mediaId, self::LOCAL_MEDIA)) {
            $path = $this->localPath($mediaId);

            return ['content' => (string) file_get_contents($path), 'mime' => (string) (mime_content_type($path) ?: 'application/octet-stream')];
        }
        $info = $this->json(fn () => $this->http($account)->get($this->url($account, $mediaId)));
        $url = (string) ($info['url'] ?? throw new WabaApiException('Meta returned no download link for this media.'));
        try {
            $file = Http::timeout((int) config('waba.timeout', 30) * 4)->withToken($this->token($account))->get($url);
        } catch (ConnectionException $e) {
            throw new WabaApiException('Could not download the media: '.$e->getMessage());
        }
        if ($file->failed()) {
            throw new WabaApiException('Could not download the media (HTTP '.$file->status().'); WhatsApp keeps received media for about 30 days.');
        }

        return ['content' => $file->body(), 'mime' => (string) ($info['mime_type'] ?? $file->header('Content-Type') ?: 'application/octet-stream')];
    }

    /**
     * A template send as the wa.jscoretech.com fields: body values in order (`parameters`), the text-header value, the
     * media header as a public link (`header_url`) or a local file (uploaded as `header_file`), and the dynamic URL
     * button values by index.
     *
     * @param  list<array<string, mixed>>  $components  the Cloud API components WabaCampaignService::components() builds
     * @return array{0: array<string, mixed>, 1: ?string}
     */
    private function jscoretechTemplate(string $to, string $template, string $language, array $components): array
    {
        $fields = ['to' => $to, 'template' => $template, 'language' => $language, 'parameters' => []];
        $headerFile = null;
        foreach ($components as $c) {
            $type = $c['type'] ?? '';
            foreach ((array) ($c['parameters'] ?? []) as $p) {
                $kind = $p['type'] ?? 'text';
                if ($type === 'body') {
                    $fields['parameters'][] = (string) ($p['text'] ?? '');
                } elseif ($type === 'header' && $kind === 'text') {
                    $fields['header_parameter'] = (string) ($p['text'] ?? '');
                } elseif ($type === 'header') {
                    $media = (array) ($p[$kind] ?? []);
                    if (isset($media['link'])) {
                        $fields['header_url'] = (string) $media['link'];
                    } elseif (isset($media['id']) && str_starts_with((string) $media['id'], self::LOCAL_MEDIA)) {
                        $headerFile = $this->localPath((string) $media['id']);
                    } else {
                        throw new WabaApiException('This header file was uploaded to Meta, not kept here: upload it again (or give a public link) for wa.jscoretech.com.');
                    }
                } elseif ($type === 'button') {
                    $fields['button_parameters'][(string) ($c['index'] ?? '0')] = (string) ($p['text'] ?? '');
                }
            }
        }
        if ($fields['parameters'] === []) {
            unset($fields['parameters']);
        }

        return [$fields, $headerFile];
    }

    /** Keep an uploaded file on the local disk; returns its `local:` media ID. */
    private function storeLocal(string $path, string $fileName): string
    {
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) ?: 'bin';
        $stored = Storage::disk('local')->putFileAs('waba-media/'.now()->format('Y/m'), new File($path), Str::uuid().'.'.$ext);

        return self::LOCAL_MEDIA.$stored;
    }

    private function localPath(string $mediaId): string
    {
        $relative = substr($mediaId, strlen(self::LOCAL_MEDIA));
        if (! str_starts_with($mediaId, self::LOCAL_MEDIA) || str_contains($relative, '..') || ! Storage::disk('local')->exists($relative)) {
            throw new WabaApiException('The file to send is no longer on this server: upload it again.');
        }

        return Storage::disk('local')->path($relative);
    }

    /** Template management through Meta's endpoints: not for wa.jscoretech.com accounts. */
    private function metaOnly(WabaAccount $account): void
    {
        if ($account->usesJscoretech()) {
            throw new WabaApiException('Not available for "'.$account->name.'": wa.jscoretech.com is used for this account.');
        }
    }

    /** The account's API key; a clear error when it cannot be decrypted (APP_KEY changed since it was saved). */
    private function token(WabaAccount $account): string
    {
        if (! $account->tokenReadable()) {
            throw new WabaApiException('The API key of "'.$account->name.'" cannot be read (the app key changed since it was saved). Edit the account in the WABA Master and enter the API key again.');
        }

        return (string) $account->access_token;
    }

    private function http(WabaAccount $account): PendingRequest
    {
        return Http::timeout((int) config('waba.timeout', 30))->acceptJson()->asJson()->withToken($this->token($account));
    }

    private function url(WabaAccount $account, string $path): string
    {
        $version = $account->api_version ?: (string) config('waba.api_version', 'v23.0');

        return rtrim((string) config('waba.graph_url', 'https://graph.facebook.com'), '/').'/'.$version.'/'.ltrim($path, '/');
    }

    /**
     * The JSON body of a successful answer; a WabaApiException for an error answer or no connection.
     *
     * @return array<string, mixed>
     */
    private function json(\Closure $request): array
    {
        try {
            /** @var Response $response */
            $response = $request();
        } catch (ConnectionException $e) {
            // cURL 28 = the request went out but no answer came in time: WhatsApp may have accepted it
            $timeout = str_contains($e->getMessage(), 'cURL error 28') || stripos($e->getMessage(), 'timed out') !== false;

            throw new WabaApiException('Could not reach the WhatsApp API: '.$e->getMessage(), null, 0, [], uncertain: $timeout, notSent: ! $timeout);
        }
        $body = (array) ($response->json() ?? []);
        if ($response->failed() || isset($body['error'])) {
            throw WabaApiException::fromResponse($response->status(), $body);
        }

        return $body;
    }
}
