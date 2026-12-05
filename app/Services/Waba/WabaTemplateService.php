<?php

declare(strict_types=1);

namespace App\Services\Waba;

use App\Exceptions\Waba\WabaApiException;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaTemplate;
use App\Services\Platform\Comms\Drivers\WhatsApp\WhatsAppCloudDriver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * WhatsApp templates: save drafts, build Meta's component payload, submit / resubmit for approval, import ("sync")
 * the WABA's templates from Meta, delete, and list the variables a campaign must fill.
 */
class WabaTemplateService
{
    /** {{1}} / {{customer_name}} */
    public const PLACEHOLDER = '/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/';

    /** Inject `WhatsAppCloudDriver`. */
    public function __construct(private readonly WhatsAppCloudDriver $api) {}

    /**
     * Validation rules of the template form.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'account_code' => ['required', 'string', Rule::exists('xlr8_waba_accounts', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'language' => ['required', 'string', 'max:15'],
            'category' => ['required', Rule::in(WabaTemplate::CATEGORIES)],
            'header_type' => ['required', Rule::in(WabaTemplate::HEADER_TYPES)],
            'header_text' => ['nullable', 'required_if:header_type,TEXT', 'string', 'max:60'],
            'header_example' => ['nullable', 'string', 'max:255'],
            'header_media' => ['nullable', 'file', 'max:16384', 'mimes:jpg,jpeg,png,mp4,pdf'],
            'body_text' => ['required', 'string', 'max:1024'],
            'body_examples' => ['nullable', 'array'],
            'body_examples.*' => ['nullable', 'string', 'max:255'],
            'footer_text' => ['nullable', 'string', 'max:60'],
            'buttons' => ['nullable', 'array', 'max:10'],
            'buttons.*.type' => ['nullable', Rule::in(WabaTemplate::BUTTON_TYPES)],
            'buttons.*.text' => ['nullable', 'required_with:buttons.*.type', 'string', 'max:25'],
            'buttons.*.url' => ['nullable', 'required_if:buttons.*.type,URL', 'url', 'max:2000'],
            'buttons.*.phone_number' => ['nullable', 'required_if:buttons.*.type,PHONE_NUMBER', 'regex:/^\+?[0-9]{8,15}$/'],
        ];
    }

    /** Field names for validation messages. */
    public function attributes(): array
    {
        return [
            'account_code' => 'WhatsApp account', 'body_text' => 'body', 'header_text' => 'header text',
            'buttons.*.text' => 'button text', 'buttons.*.url' => 'button URL', 'buttons.*.phone_number' => 'button phone number',
        ];
    }

    /**
     * Create or update a draft from the form. A new media file replaces the sample (and its Meta handle).
     *
     * @param  array<string, mixed>  $data
     */
    public function save(?WabaTemplate $template, array $data, ?UploadedFile $media = null): WabaTemplate
    {
        $data = Validator::make($data + ['header_media' => $media], $this->rules(), [
            'name.regex' => 'The name may only hold lower-case letters, digits and underscores (e.g. diwali_offer_2026).',
        ], $this->attributes())->validate();

        $body = trim((string) $data['body_text']);
        $this->assertPositional($body, 'body_text');
        $headerText = $data['header_type'] === 'TEXT' ? trim((string) $data['header_text']) : null;
        if ($headerText !== null) {
            $this->assertPositional($headerText, 'header_text', 1);
        }
        $bodyVars = count($this->variables($body));
        $examples = array_slice(array_map(fn ($v) => trim((string) $v), array_values((array) ($data['body_examples'] ?? []))), 0, $bodyVars);
        if (count(array_filter($examples, fn ($v) => $v !== '')) < $bodyVars) {
            throw ValidationException::withMessages(['body_examples' => 'Give an example value for every body variable ({{1}}, {{2}} …); Meta needs them to review the template.']);
        }
        if ($headerText !== null && $this->variables($headerText) !== [] && trim((string) ($data['header_example'] ?? '')) === '') {
            throw ValidationException::withMessages(['header_example' => 'Give an example value for the header variable {{1}}.']);
        }
        if (in_array($data['header_type'], WabaTemplate::MEDIA_HEADERS, true) && ! $media && ! $template?->header_media_path) {
            throw ValidationException::withMessages(['header_media' => 'Upload a sample '.strtolower($data['header_type']).' for the header; Meta needs it to review the template.']);
        }

        $exists = WabaTemplate::query()->where('account_code', $data['account_code'])->where('name', $data['name'])
            ->where('language', $data['language'])->when($template, fn ($q) => $q->whereKeyNot($template->id))->exists();
        if ($exists) {
            throw ValidationException::withMessages(['name' => 'This account already has a template with this name and language.']);
        }

        $buttons = collect((array) ($data['buttons'] ?? []))
            ->filter(fn ($b) => ! empty($b['type']) && trim((string) ($b['text'] ?? '')) !== '')
            ->map(fn ($b) => array_filter([
                'type' => $b['type'],
                'text' => trim((string) $b['text']),
                'url' => $b['type'] === 'URL' ? trim((string) $b['url']) : null,
                'phone_number' => $b['type'] === 'PHONE_NUMBER' ? '+'.ltrim(trim((string) $b['phone_number']), '+') : null,
            ]))->values()->all();

        $template ??= new WabaTemplate(['code' => $this->nextCode(), 'status' => 'DRAFT']);
        $template->fill([
            'account_code' => (string) $data['account_code'],
            'name' => $data['name'],
            'language' => $data['language'],
            'category' => $data['category'],
            'parameter_format' => 'POSITIONAL',
            'header_type' => $data['header_type'],
            'header_text' => $headerText,
            'header_example' => $headerText !== null ? (trim((string) ($data['header_example'] ?? '')) ?: null) : null,
            'body_text' => $body,
            'body_examples' => $examples ?: null,
            'footer_text' => trim((string) ($data['footer_text'] ?? '')) ?: null,
            'buttons' => $buttons ?: null,
        ]);
        if (! $template->hasMediaHeader()) {
            $template->header_media_path = null;
            $template->header_handle = null;
        } elseif ($media) {
            if ($template->header_media_path) {
                Storage::disk('public')->delete($template->header_media_path);
            }
            $template->header_media_path = $media->store('waba/templates', 'public');
            $template->header_handle = null;
        }
        $template->save();

        return $template;
    }

    /**
     * Send the template to Meta for approval: a new one is created, a rejected one is edited (same template ID).
     *
     * @throws WabaApiException
     */
    public function submit(WabaTemplate $template): WabaTemplate
    {
        if (! $template->isEditable()) {
            throw new WabaApiException('Only a draft or a rejected template can be submitted.');
        }
        $account = $template->account;
        if ($account->usesJscoretech()) {
            return $this->submitToJscoretech($template);
        }
        if ($template->hasMediaHeader() && ! $template->header_handle) {
            $path = Storage::disk('public')->path((string) $template->header_media_path);
            $template->header_handle = $this->api->uploadTemplateSample($account, $path, (string) (mime_content_type($path) ?: 'application/octet-stream'));
            $template->save();
        }

        $components = $this->components($template);
        if ($template->meta_template_id) {
            $this->api->editTemplate($account, $template->meta_template_id, ['category' => $template->category, 'components' => $components]);
            $status = 'PENDING';
        } else {
            $answer = $this->api->createTemplate($account, [
                'name' => $template->name, 'language' => $template->language, 'category' => $template->category, 'components' => $components,
            ]);
            $template->meta_template_id = (string) ($answer['id'] ?? '');
            $status = strtoupper((string) ($answer['status'] ?? 'PENDING'));
            if (! empty($answer['category']) && in_array(strtoupper($answer['category']), WabaTemplate::CATEGORIES, true)) {
                $template->category = strtoupper($answer['category']);   // Meta may re-categorise
            }
        }
        $template->fill(['status' => $status, 'rejection_reason' => null, 'meta_components' => $components, 'submitted_at' => now()])->save();

        return $template;
    }

    /**
     * Import every template of the account from Meta: updates the known ones (status, content), adds the others.
     *
     * @return array{created: int, updated: int}
     */
    public function sync(WabaAccount $account): array
    {
        $created = 0;
        $updated = 0;
        $remotes = $account->usesJscoretech() ? $this->api->jscoretech()->templates($account) : $this->api->templates($account);
        foreach ($remotes as $remote) {
            $fields = $account->usesJscoretech() ? $this->fromJscoretech($remote) : $this->fromMeta($remote);
            if ($fields['name'] === '') {
                continue;
            }
            $remote = ['id' => $fields['meta_template_id'], 'name' => $fields['name'], 'language' => $fields['language']];
            $local = WabaTemplate::query()->where('account_code', $account->code)
                ->where(fn ($q) => $q->where('meta_template_id', (string) $remote['id'])
                    ->orWhere(fn ($q) => $q->where('name', $remote['name'])->where('language', $remote['language'])))
                ->first();
            if ($local) {
                if ($local->header_handle && $local->hasMediaHeader()) {
                    unset($fields['header_handle']);
                }
                $local->fill($fields)->save();
                $updated++;
            } else {
                WabaTemplate::create($fields + ['account_code' => $account->code, 'code' => $this->nextCode()]);
                $created++;
            }
        }

        return ['created' => $created, 'updated' => $updated];
    }

    /** Delete the template here and, when it reached Meta, there too (this language only). */
    public function delete(WabaTemplate $template): void
    {
        // wa.jscoretech.com has no delete endpoint: the template is removed here only (delete it in WhatsApp Manager too)
        if ($template->meta_template_id && ! $template->account?->usesJscoretech()) {
            try {
                $this->api->deleteTemplate($template->account, $template->name, $template->meta_template_id);
            } catch (WabaApiException $e) {
                // already gone at Meta (deleted in WhatsApp Manager): delete locally anyway
                if (! str_contains(strtolower($e->getMessage()), 'not found') && ! str_contains(strtolower($e->getMessage()), 'does not exist')) {
                    throw $e;
                }
            }
        }
        if ($template->header_media_path) {
            Storage::disk('public')->delete($template->header_media_path);
        }
        $template->delete();
    }

    /** A status change pushed by Meta's webhook (message_template_status_update). */
    public function applyStatusUpdate(string $metaTemplateId, string $event, ?string $reason): void
    {
        $status = match (strtoupper($event)) {
            'APPROVED' => 'APPROVED', 'REJECTED' => 'REJECTED', 'PENDING' => 'PENDING', 'PAUSED' => 'PAUSED',
            'DISABLED', 'PENDING_DELETION', 'DELETED' => 'DISABLED', 'FLAGGED' => 'PAUSED',
            default => null,
        };
        if ($status === null) {
            return;
        }
        WabaTemplate::query()->where('meta_template_id', $metaTemplateId)->get()
            ->each(fn (WabaTemplate $t) => $t->fill(['status' => $status, 'rejection_reason' => $status === 'REJECTED' ? $reason : null])->save());
    }

    /**
     * The variables a campaign fills for this template, in send order:
     * [{key: header.1 | body.1 | body.customer_name | button.0, label, example}].
     *
     * @return list<array{key: string, label: string, example: ?string}>
     */
    public function placeholders(WabaTemplate $template): array
    {
        $out = [];
        if ($template->header_type === 'TEXT' && $template->header_text) {
            foreach ($this->variables($template->header_text) as $var) {
                $out[] = ['key' => 'header.'.$var, 'label' => 'Header {{'.$var.'}}', 'example' => $template->header_example];
            }
        }
        $examples = array_values((array) $template->body_examples);
        foreach ($this->variables($template->body_text) as $i => $var) {
            $out[] = ['key' => 'body.'.$var, 'label' => 'Body {{'.$var.'}}', 'example' => $examples[$i] ?? null];
        }
        foreach ((array) $template->buttons as $index => $button) {
            if (($button['type'] ?? null) === 'URL' && $this->variables((string) ($button['url'] ?? '')) !== []) {
                $out[] = ['key' => 'button.'.$index, 'label' => 'Button "'.($button['text'] ?? '').'" URL {{1}}', 'example' => $button['example'] ?? null];
            }
        }

        return $out;
    }

    /**
     * The message text as the customer sees it: header line, body and footer with the sent values filled in
     * (from the message `components`), for the inbox history.
     *
     * @param  list<array<string, mixed>>  $components
     */
    public function renderText(WabaTemplate $template, array $components): string
    {
        $fill = function (string $text, string $type) use ($components): string {
            $parameters = (array) (collect($components)->firstWhere('type', $type)['parameters'] ?? []);
            foreach ($this->variables($text) as $i => $var) {
                $value = $parameters[$i]['text'] ?? null;
                if ($value !== null) {
                    $text = (string) preg_replace_callback('/\{\{\s*'.preg_quote($var, '/').'\s*\}\}/', fn () => (string) $value, $text);
                }
            }

            return $text;
        };
        $parts = [];
        if ($template->header_type === 'TEXT' && $template->header_text) {
            $parts[] = '*'.$fill($template->header_text, 'header').'*';
        }
        $parts[] = $fill($template->body_text, 'body');
        if ($template->footer_text) {
            $parts[] = '_'.$template->footer_text.'_';
        }

        return implode("\n\n", $parts);
    }

    /**
     * The distinct variable names of a text in order of first use ("1", "2" or "customer_name").
     *
     * @return list<string>
     */
    public function variables(string $text): array
    {
        preg_match_all(self::PLACEHOLDER, $text, $m);

        return array_values(array_unique($m[1]));
    }

    /**
     * Meta's `components` for creating / editing the template.
     *
     * @return list<array<string, mixed>>
     */
    public function components(WabaTemplate $template): array
    {
        $components = [];
        if ($template->header_type === 'TEXT') {
            $header = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $template->header_text];
            if ($this->variables((string) $template->header_text) !== []) {
                $header['example'] = ['header_text' => [(string) $template->header_example]];
            }
            $components[] = $header;
        } elseif ($template->hasMediaHeader()) {
            $components[] = ['type' => 'HEADER', 'format' => $template->header_type, 'example' => ['header_handle' => [(string) $template->header_handle]]];
        }

        $body = ['type' => 'BODY', 'text' => $template->body_text];
        if ($this->variables($template->body_text) !== []) {
            $body['example'] = ['body_text' => [array_values((array) $template->body_examples)]];
        }
        $components[] = $body;

        if ($template->footer_text) {
            $components[] = ['type' => 'FOOTER', 'text' => $template->footer_text];
        }
        if ($template->buttons) {
            $components[] = ['type' => 'BUTTONS', 'buttons' => array_map(fn (array $b) => array_filter([
                'type' => $b['type'], 'text' => $b['text'], 'url' => $b['url'] ?? null, 'phone_number' => $b['phone_number'] ?? null,
                'example' => isset($b['example']) ? [$b['example']] : null,
            ]), $template->buttons)];
        }

        return $components;
    }

    /**
     * A Meta template (from the list API) as template columns.
     *
     * @param  array<string, mixed>  $remote
     * @return array<string, mixed>
     */
    public function fromMeta(array $remote): array
    {
        $fields = [
            'name' => (string) $remote['name'],
            'language' => (string) $remote['language'],
            'category' => in_array(strtoupper((string) ($remote['category'] ?? '')), WabaTemplate::CATEGORIES, true) ? strtoupper($remote['category']) : 'MARKETING',
            'parameter_format' => strtoupper((string) ($remote['parameter_format'] ?? 'POSITIONAL')) === 'NAMED' ? 'NAMED' : 'POSITIONAL',
            'meta_template_id' => (string) $remote['id'],
            'status' => in_array(strtoupper((string) ($remote['status'] ?? '')), WabaTemplate::STATUSES, true) ? strtoupper($remote['status']) : 'DISABLED',
            'rejection_reason' => ($remote['rejected_reason'] ?? 'NONE') !== 'NONE' ? ($remote['rejected_reason'] ?? null) : null,
            'meta_components' => $remote['components'] ?? [],
            'synced_at' => now(),
            'header_type' => 'NONE', 'header_text' => null, 'header_example' => null, 'header_handle' => null,
            'body_text' => '', 'body_examples' => null, 'footer_text' => null, 'buttons' => null,
        ];
        foreach ((array) ($remote['components'] ?? []) as $c) {
            switch (strtoupper((string) ($c['type'] ?? ''))) {
                case 'HEADER':
                    $format = strtoupper((string) ($c['format'] ?? 'TEXT'));
                    $fields['header_type'] = in_array($format, WabaTemplate::HEADER_TYPES, true) ? $format : 'NONE';
                    if ($format === 'TEXT') {
                        $fields['header_text'] = mb_substr((string) ($c['text'] ?? ''), 0, 60);
                        $fields['header_example'] = $c['example']['header_text'][0] ?? ($c['example']['header_text_named_params'][0]['example'] ?? null);
                    } else {
                        $fields['header_handle'] = $c['example']['header_handle'][0] ?? null;
                    }
                    break;
                case 'BODY':
                    $fields['body_text'] = (string) ($c['text'] ?? '');
                    $fields['body_examples'] = $c['example']['body_text'][0]
                        ?? (isset($c['example']['body_text_named_params']) ? array_column($c['example']['body_text_named_params'], 'example') : null);
                    break;
                case 'FOOTER':
                    $fields['footer_text'] = mb_substr((string) ($c['text'] ?? ''), 0, 60);
                    break;
                case 'BUTTONS':
                    $fields['buttons'] = array_values(array_map(fn ($b) => array_filter([
                        'type' => strtoupper((string) ($b['type'] ?? '')), 'text' => $b['text'] ?? null, 'url' => $b['url'] ?? null,
                        'phone_number' => $b['phone_number'] ?? null, 'example' => $b['example'][0] ?? null,
                    ]), (array) ($c['buttons'] ?? [])));
                    break;
            }
        }

        return $fields;
    }

    /**
     * Submit to wa.jscoretech.com (POST /templates). That API has no template edit, so a rejected template that was
     * already submitted cannot be resubmitted under the same name.
     */
    private function submitToJscoretech(WabaTemplate $template): WabaTemplate
    {
        if ($template->meta_template_id) {
            throw new WabaApiException('wa.jscoretech.com cannot edit a submitted template: save it under a new name and submit that.');
        }
        if (! in_array($template->category, ['MARKETING', 'UTILITY'], true)) {
            throw new WabaApiException('wa.jscoretech.com creates MARKETING or UTILITY templates only.');
        }
        $sample = $template->hasMediaHeader() && $template->header_media_path ? Storage::disk('public')->path((string) $template->header_media_path) : null;
        if ($template->hasMediaHeader() && ($sample === null || ! is_file($sample))) {
            throw new WabaApiException('Upload the sample '.strtolower($template->header_type).' of the header first.');
        }
        $answer = $this->api->jscoretech()->createTemplate($template->account, $template, $sample);
        $remote = (array) ($answer['template'] ?? $answer);
        $status = strtoupper((string) ($remote['status'] ?? 'PENDING'));
        $template->fill([
            'meta_template_id' => (string) ($remote['id'] ?? $remote['template_id'] ?? $remote['meta_template_id'] ?? $template->name),
            'status' => in_array($status, WabaTemplate::STATUSES, true) ? $status : 'PENDING',
            'rejection_reason' => null, 'meta_components' => $this->components($template), 'submitted_at' => now(),
        ])->save();

        return $template;
    }

    /**
     * A template from wa.jscoretech.com's list (GET /templates) as template columns. The collection does not spell out
     * the fields, so Meta's `components` format is used when present, else the field names of its create request
     * (body, header_type / header, footer, buttons, body_examples).
     *
     * @param  array<string, mixed>  $remote
     * @return array<string, mixed>
     */
    public function fromJscoretech(array $remote): array
    {
        $id = (string) ($remote['id'] ?? $remote['template_id'] ?? $remote['meta_template_id'] ?? $remote['name'] ?? '');
        $base = ['name' => (string) ($remote['name'] ?? ''), 'language' => (string) ($remote['language'] ?? $remote['lang'] ?? 'en'), 'id' => $id,
            'category' => $remote['category'] ?? null, 'status' => $remote['status'] ?? 'APPROVED',
            'rejected_reason' => $remote['rejected_reason'] ?? $remote['rejection_reason'] ?? null, 'parameter_format' => $remote['parameter_format'] ?? null];
        if (is_array($remote['components'] ?? null)) {
            return $this->fromMeta($base + ['components' => $remote['components']]);
        }

        $fields = $this->fromMeta($base + ['components' => []]);
        $header = $remote['header'] ?? null;
        $headerType = strtoupper((string) (is_array($header) ? ($header['type'] ?? $header['format'] ?? 'NONE') : ($remote['header_type'] ?? ($header ? 'TEXT' : 'NONE'))));
        $fields['header_type'] = in_array($headerType, WabaTemplate::HEADER_TYPES, true) ? $headerType : 'NONE';
        if ($fields['header_type'] === 'TEXT') {
            $fields['header_text'] = mb_substr((string) (is_array($header) ? ($header['text'] ?? '') : ($remote['header_text'] ?? $header)), 0, 60);
        }
        $fields['body_text'] = (string) ($remote['body'] ?? $remote['body_text'] ?? $remote['text'] ?? '');
        $fields['body_examples'] = isset($remote['body_examples']) ? array_values((array) $remote['body_examples']) : null;
        $fields['footer_text'] = ($remote['footer'] ?? $remote['footer_text'] ?? null) !== null ? mb_substr((string) ($remote['footer'] ?? $remote['footer_text']), 0, 60) : null;
        $buttons = array_values(array_filter((array) ($remote['buttons'] ?? []), 'is_array'));
        $fields['buttons'] = $buttons ? array_map(fn (array $b) => array_filter([
            'type' => strtoupper((string) ($b['type'] ?? 'QUICK_REPLY')), 'text' => $b['text'] ?? null, 'url' => $b['url'] ?? null,
            'phone_number' => $b['phone'] ?? $b['phone_number'] ?? null, 'example' => is_array($b['example'] ?? null) ? ($b['example'][0] ?? null) : ($b['example'] ?? null),
        ]), $buttons) : null;
        if (! isset($remote['parameter_format']) && preg_match('/\{\{\s*[A-Za-z_][A-Za-z0-9_]*\s*\}\}/', $fields['body_text'])) {
            $fields['parameter_format'] = 'NAMED';
        }

        return $fields;
    }

    /** Templates made here use numbered variables {{1}}, {{2}} … in order, at most $max of them. */
    private function assertPositional(string $text, string $field, ?int $max = null): void
    {
        $vars = $this->variables($text);
        foreach ($vars as $i => $var) {
            if ((string) ($i + 1) !== $var) {
                throw ValidationException::withMessages([$field => 'Number the variables {{1}}, {{2}}, {{3}} … in order, starting at {{1}}.']);
            }
        }
        if ($max !== null && count($vars) > $max) {
            throw ValidationException::withMessages([$field => 'The header can hold only one variable, {{1}}.']);
        }
    }

    /** The next template code: WT + 6 digits (the highest stored number + 1, deleted ones included). */
    private function nextCode(): string
    {
        $last = WabaTemplate::withTrashed()->where('code', 'like', 'WT%')->orderByDesc('id')->value('code');

        return 'WT'.str_pad((string) ((int) substr((string) $last, 2) + 1), 6, '0', STR_PAD_LEFT);
    }
}
