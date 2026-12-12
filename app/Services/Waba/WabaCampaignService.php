<?php

declare(strict_types=1);

namespace App\Services\Waba;

use App\Exceptions\Waba\MissingValueException;
use App\Exceptions\Waba\WabaApiException;
use App\Jobs\Waba\WabaSendCampaignJob;
use App\Models\User;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaTemplate;
use App\Services\Platform\Comms\ContactService;
use App\Services\Platform\Comms\Drivers\WhatsApp\WhatsAppCloudDriver;
use App\Services\Sales\Enquiry\EnquiryAudienceService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * WhatsApp marketing campaigns: create one from an Excel upload, pasted contacts or a saved enquiry filter, map the template variables to the
 * contact columns, test, launch now or schedule, send in queued batches, follow delivery from the webhook, cancel.
 * DEC-291 (ported from the WABA team's module): the only writer of `xlr8_waba_campaigns` and
 * `xlr8_waba_campaign_recipients` (DEC-177 sole writer); campaigns are coded WC{year}{6 digits}; contacts keep the
 * enquiry reference (`enquiry_ref`, XENQ-{id}) they came from.
 */
class WabaCampaignService
{
    public const SOURCES = ['column', 'name', 'phone', 'static'];

    /** Inject `WhatsAppCloudDriver`, `WabaTemplateService`, `WabaContactParser`, `ContactService` and `EnquiryAudienceService`. */
    public function __construct(
        private readonly WhatsAppCloudDriver $api,
        private readonly WabaTemplateService $templates,
        private readonly WabaContactParser $parser,
        private readonly ContactService $contacts,
        private readonly EnquiryAudienceService $audience,
    ) {}

    /** Header of the enquiry column in contacts built from a saved filter (kept out of the variable columns). */
    public const ENQUIRY_COLUMN = 'Enquiry';

    /**
     * Create a DRAFT campaign and its recipients. Returns the campaign and the upload report.
     * Contacts: EXCEL (file), PASTE (contacts_text) or ENQUIRY (enquiry_filter_name: a saved filter of Sales → Enquiry
     * Filter; `$as` needs the filter page's audience right).
     *
     * @param  array<string, mixed>  $data  name, account_code, template_code, contact_source, contacts_text, enquiry_filter_name
     * @return array{campaign: WabaCampaign, invalid: list<array{line: int, value: string, reason: string}>, duplicates: int}
     */
    public function create(array $data, ?UploadedFile $file = null, ?User $as = null): array
    {
        [$data, $template, $parsed] = $this->intake($data, $file, $as);

        $campaign = DB::transaction(function () use ($data, $template, $parsed) {
            $campaign = WabaCampaign::create([
                'code' => $this->nextCode(),
                'account_code' => (string) $data['account_code'],
                'template_code' => $template->code,
                'name' => trim((string) $data['name']),
                'purpose_code' => (string) $data['purpose_code'],   // DEC-368
                'status' => 'DRAFT',
                'contact_source' => $data['contact_source'],
                'enquiry_filter_name' => $data['contact_source'] === 'ENQUIRY' ? (string) $data['enquiry_filter_name'] : null,
                'columns' => array_values(array_diff($parsed['columns'], [self::ENQUIRY_COLUMN])),
                'variable_map' => $this->defaultMap($template, array_values(array_diff($parsed['columns'], [self::ENQUIRY_COLUMN]))),
                'total_count' => count($parsed['rows']),
                'invalid_count' => count($parsed['invalid']) + $parsed['duplicates'],
            ]);
            $now = now();
            foreach (array_chunk($parsed['rows'], 1000) as $chunk) {
                WabaCampaignRecipient::query()->insert(array_map(function (array $r) use ($campaign, $now) {
                    $enquiryRef = $r['data'][self::ENQUIRY_COLUMN] ?? null;
                    unset($r['data'][self::ENQUIRY_COLUMN]);

                    return [
                        'campaign_code' => $campaign->code, 'phone' => $r['phone'], 'name' => $r['name'],
                        'data' => $r['data'] ? json_encode($r['data'], JSON_UNESCAPED_UNICODE) : null,
                        'enquiry_ref' => $enquiryRef !== null && preg_match('/^XENQ-\d+$/i', (string) $enquiryRef) ? strtoupper((string) $enquiryRef) : null,
                        'status' => 'PENDING', 'created_at' => $now, 'updated_at' => $now,
                    ];
                }, $chunk));
            }

            return $campaign;
        });

        return ['campaign' => $campaign, 'invalid' => $parsed['invalid'], 'duplicates' => $parsed['duplicates']];
    }

    /**
     * What create() would add, without saving anything: the recipient count, invalid numbers, duplicates, numbers on
     * the opt-out list and the template's variables — shown before the user confirms.
     *
     * @param  array<string, mixed>  $data
     * @return array{recipients: int, invalid: int, invalid_samples: list<array{line: int, value: string, reason: string}>, duplicates: int, opted_out: int, columns: list<string>, variables: list<string>, sample: list<array{phone: string, name: ?string}>}
     */
    public function preview(array $data, ?UploadedFile $file = null, ?User $as = null): array
    {
        [, $template, $parsed] = $this->intake($data, $file, $as);
        $optedOut = 0;
        foreach (array_chunk(array_column($parsed['rows'], 'phone'), 1000) as $phones) {
            foreach ($phones as $phone) {
                $optedOut += $this->optedOut($phone) ? 1 : 0;
            }
        }

        return [
            'recipients' => count($parsed['rows']),
            'invalid' => count($parsed['invalid']),
            'invalid_samples' => array_slice($parsed['invalid'], 0, 10),
            'duplicates' => $parsed['duplicates'],
            'opted_out' => $optedOut,
            'columns' => $parsed['columns'],
            'variables' => array_column($this->templates->placeholders($template), 'label'),
            'sample' => array_map(fn ($r) => ['phone' => '+'.$r['phone'], 'name' => $r['name']], array_slice($parsed['rows'], 0, 5)),
        ];
    }

    /**
     * Validate the form and read the contacts from the chosen source (one normaliser for every source).
     *
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: WabaTemplate, 2: array{columns: list<string>, rows: list<array{phone: string, name: ?string, data: array<string, string>}>, invalid: list<array{line: int, value: string, reason: string}>, duplicates: int}}
     */
    private function intake(array $data, ?UploadedFile $file, ?User $as): array
    {
        $data = Validator::make($data + ['contacts_file' => $file], [
            'name' => ['required', 'string', 'max:150'],
            'purpose_code' => ['required', 'string', Rule::in(array_keys(WabaCampaign::purposes()))],   // DEC-368
            'account_code' => ['required', 'string', Rule::exists('xlr8_waba_accounts', 'code')->whereNull('deleted_at')->where('is_active', true)],
            'template_code' => ['required', 'string'],
            'contact_source' => ['required', Rule::in(WabaCampaign::SOURCES)],
            'contacts_file' => ['nullable', 'required_if:contact_source,EXCEL', 'file', 'mimes:xlsx,xls,csv,txt', 'max:'.(int) config('waba.max_upload_kb', 10240)],
            'contacts_text' => ['nullable', 'required_if:contact_source,PASTE', 'string'],
            'enquiry_filter_name' => ['nullable', 'required_if:contact_source,ENQUIRY', 'string', 'max:100'],
        ], [
            'contacts_file.required_if' => 'Choose the Excel / CSV file with the contacts.',
            'contacts_text.required_if' => 'Paste the contacts: one per line, number first.',
            'enquiry_filter_name.required_if' => 'Pick a saved enquiry filter.',
        ], ['account_code' => 'WhatsApp account', 'template_code' => 'template'])->validate();

        $template = WabaTemplate::query()->where('account_code', $data['account_code'])->where('code', $data['template_code'])->first();
        if (! $template || $template->status !== 'APPROVED') {
            throw ValidationException::withMessages(['template_code' => 'Pick an APPROVED template of the chosen WhatsApp account.']);
        }

        $parsed = match ($data['contact_source']) {
            'EXCEL' => $this->parser->fromUpload($file),
            'PASTE' => $this->parser->fromText((string) $data['contacts_text']),
            default => $this->fromSavedFilter((string) $data['enquiry_filter_name'], $as),
        };

        return [$data, $template, $parsed];
    }

    /**
     * The contacts of a saved enquiry filter (Sales → Enquiry Filter), newest enquiry first, through the same parser
     * as uploads: Phone, Name, Enquiry (XENQ-{id}) and the enquiry fields as columns for the variables.
     *
     * @return array{columns: list<string>, rows: list<array{phone: string, name: ?string, data: array<string, string>}>, invalid: list<array{line: int, value: string, reason: string}>, duplicates: int}
     */
    public function fromSavedFilter(string $filterName, ?User $as): array
    {
        if ($as !== null && ! $this->audience->canSee($as)) {
            throw ValidationException::withMessages(['enquiry_filter_name' => 'You do not have permission to use saved enquiry filters.']);
        }
        try {
            $filter = $this->audience->savedFilter($filterName);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages(['enquiry_filter_name' => 'That saved enquiry filter no longer exists.']);
        }
        $fields = ['segment' => 'Segment', 'model' => 'Model', 'variant' => 'Variant', 'district' => 'District', 'tehsil' => 'Tehsil', 'enquiry_stage' => 'Stage'];
        $rows = [];
        $this->audience->eachForSaved($filter, function (array $chunk) use (&$rows, $fields): void {
            foreach ($chunk as $r) {
                $line = [(string) $r['customer_mobile'], (string) $r['customer_name'], (string) $r['enquiry_no']];
                foreach (array_keys($fields) as $f) {
                    $line[] = (string) ($r[$f] ?? '');
                }
                $rows[] = $line;
            }
        });
        if ($rows === []) {
            throw ValidationException::withMessages(['enquiry_filter_name' => 'The saved filter "'.$filter->name.'" matches no enquiry.']);
        }
        // newest enquiry first, so a number's newest enquiry (and name) wins the de-duplication
        usort($rows, fn ($a, $b) => (int) preg_replace('/\D/', '', $b[2]) <=> (int) preg_replace('/\D/', '', $a[2]));

        return $this->parser->parse([['Phone', 'Name', self::ENQUIRY_COLUMN, ...array_values($fields)], ...$rows]);
    }

    /** On the WhatsApp opt-out list (STOP), or the person refused WhatsApp (consent row granted = false). */
    public function optedOut(string $phone): bool
    {
        if ($this->contacts->suppressed('WHATSAPP', '+'.$phone)) {
            return true;
        }
        $person = rescue(fn () => $this->contacts->personByAddress('+'.$phone, 'WHATSAPP'), null, false);

        return $person !== null && $this->contacts->hasOptedOut($person, 'WHATSAPP');
    }

    /**
     * Save the variable mapping and the header media of a DRAFT campaign.
     *
     * @param  array<string, array{source?: string, value?: string, fallback?: string}>  $map
     */
    public function saveSetup(WabaCampaign $campaign, array $map, ?string $mediaUrl, ?UploadedFile $mediaFile): WabaCampaign
    {
        if (! $campaign->isEditable()) {
            throw ValidationException::withMessages(['campaign' => 'Only a draft campaign can be changed.']);
        }
        $clean = [];
        $errors = [];
        foreach ($this->templates->placeholders($campaign->template) as $p) {
            $entry = (array) ($map[$p['key']] ?? []);
            $source = (string) ($entry['source'] ?? '');
            $value = trim((string) ($entry['value'] ?? ''));
            $fallback = trim((string) ($entry['fallback'] ?? ''));
            if (! in_array($source, self::SOURCES, true)) {
                $errors['map.'.$p['key']] = 'Choose where '.$p['label'].' comes from.';
            } elseif ($source === 'column' && ! in_array($value, (array) $campaign->columns, true)) {
                $errors['map.'.$p['key']] = 'Choose a column for '.$p['label'].'.';
            } elseif ($source === 'static' && $value === '') {
                $errors['map.'.$p['key']] = 'Type the text for '.$p['label'].'.';
            }
            $clean[$p['key']] = ['source' => $source, 'value' => in_array($source, ['column', 'static'], true) ? $value : null, 'fallback' => $fallback ?: null];
        }

        $template = $campaign->template;
        $mediaUrl = trim((string) $mediaUrl) ?: null;
        if ($template->hasMediaHeader()) {
            if ($mediaUrl && ! filter_var($mediaUrl, FILTER_VALIDATE_URL)) {
                $errors['header_media_url'] = 'The media link must be a full https:// URL.';
            }
            if ($mediaFile) {
                $rules = ['IMAGE' => 'mimes:jpg,jpeg,png|max:5120', 'VIDEO' => 'mimes:mp4,3gp|max:16384', 'DOCUMENT' => 'mimes:pdf|max:102400'];
                $check = Validator::make(['header_media_file' => $mediaFile], ['header_media_file' => 'file|'.$rules[$template->header_type]], [], ['header_media_file' => 'header '.strtolower($template->header_type)]);
                if ($check->fails()) {
                    $errors['header_media_file'] = $check->errors()->first('header_media_file');
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $campaign->variable_map = $clean;
        if ($template->hasMediaHeader()) {
            if ($mediaFile) {
                $campaign->header_media_id = $this->api->uploadMedia($campaign->account, $mediaFile->getRealPath(), (string) $mediaFile->getMimeType(), $mediaFile->getClientOriginalName());
                $campaign->header_media_name = mb_substr($mediaFile->getClientOriginalName(), 0, 255);
                $campaign->header_media_url = null;
            } elseif ($mediaUrl) {
                $campaign->header_media_url = $mediaUrl;
                $campaign->header_media_id = null;
                $campaign->header_media_name = null;
            }
        }
        $campaign->save();

        return $campaign;
    }

    /**
     * What still blocks the launch (empty when ready).
     *
     * @return list<string>
     */
    public function problems(WabaCampaign $campaign): array
    {
        $problems = [];
        if ($blocked = WhatsAppCloudDriver::blockedReason()) {
            $problems[] = $blocked;
        }
        $template = $campaign->template;
        if (! $campaign->account || ! $campaign->account->is_active) {
            $problems[] = 'The WABA account is inactive or deleted.';
        }
        if (! $template || $template->status !== 'APPROVED') {
            $problems[] = 'The template is not APPROVED (now: '.($template->status ?? 'deleted').').';
        }
        if ($template) {
            foreach ($this->templates->placeholders($template) as $p) {
                $entry = $campaign->variable_map[$p['key']] ?? null;
                if (! $entry || ! in_array($entry['source'] ?? null, self::SOURCES, true)) {
                    $problems[] = $p['label'].' is not mapped.';
                }
            }
            if ($template->hasMediaHeader() && ! $campaign->header_media_id && ! $campaign->header_media_url) {
                $problems[] = 'The template has a '.strtolower($template->header_type).' header: upload the file or give its link.';
            }
        }
        if (! WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('status', 'PENDING')->exists()) {
            $problems[] = 'There are no contacts left to send to.';
        }

        return $problems;
    }

    /** Launch now, or schedule when $at is in the future. */
    public function launch(WabaCampaign $campaign, ?Carbon $at = null): WabaCampaign
    {
        if (! $campaign->canLaunch()) {
            throw ValidationException::withMessages(['campaign' => 'This campaign is '.strtolower($campaign->status).'; it cannot be launched.']);
        }
        if ($problems = $this->problems($campaign)) {
            throw ValidationException::withMessages(['campaign' => implode(' ', $problems)]);
        }
        if ($at && $at->isFuture()) {
            $campaign->fill(['status' => 'SCHEDULED', 'scheduled_at' => $at, 'last_error' => null])->save();

            return $campaign;
        }

        return $this->start($campaign);
    }

    /** Mark RUNNING and queue the first batch (also used by the scheduler for due campaigns). */
    public function start(WabaCampaign $campaign): WabaCampaign
    {
        $campaign->fill(['status' => 'RUNNING', 'started_at' => $campaign->started_at ?? now(), 'last_error' => null])->save();
        WabaSendCampaignJob::dispatch($campaign->code);

        return $campaign;
    }

    /** Start every SCHEDULED campaign whose time has come. Returns how many started. */
    public function startDue(): int
    {
        $started = 0;
        WabaCampaign::query()->where('status', 'SCHEDULED')->where('scheduled_at', '<=', now())->get()
            ->each(function (WabaCampaign $c) use (&$started) {
                // claim it: a second scheduler run (or server) finds 0 rows and leaves it alone
                if (WabaCampaign::query()->whereKey($c->id)->where('status', 'SCHEDULED')->update(['status' => 'RUNNING', 'updated_at' => now()]) === 0) {
                    return;
                }
                $c->status = 'RUNNING';
                if ($problems = $this->problems($c)) {
                    $c->fill(['status' => 'FAILED', 'last_error' => mb_substr(implode(' ', $problems), 0, 500)])->save();

                    return;
                }
                $this->start($c);
                $started++;
            });

        return $started;
    }

    /** Stop a scheduled or running campaign; unsent contacts stay PENDING. */
    public function cancel(WabaCampaign $campaign): WabaCampaign
    {
        if (! $campaign->canCancel()) {
            throw ValidationException::withMessages(['campaign' => 'Only a scheduled or running campaign can be cancelled.']);
        }
        $campaign->fill(['status' => 'CANCELLED', 'completed_at' => now()])->save();

        return $campaign;
    }

    /** Delete (soft) a campaign that is not scheduled or running; its contacts stay for the reports. */
    public function delete(WabaCampaign $campaign): void
    {
        if (in_array($campaign->status, ['SCHEDULED', 'RUNNING'], true)) {
            throw ValidationException::withMessages(['campaign' => 'Cancel the campaign before deleting it.']);
        }
        $campaign->delete();
    }

    /**
     * Send the next batch of PENDING recipients. Returns `more` (queue the next batch), `retry` (rate-limited by the
     * provider: queue it again after a pause), `wait` (this minute's sending limit of the account is used up, MOM 6:
     * queue it again after `secondsUntilSendable()`) or `done`.
     */
    public function sendNextBatch(string $campaignCode): string
    {
        $campaign = WabaCampaign::query()->with(['account', 'template'])->where('code', $campaignCode)->first();
        if (! $campaign || $campaign->status !== 'RUNNING') {
            return 'done';
        }
        if ($blocked = WhatsAppCloudDriver::blockedReason()) {   // .env changed while it ran: stop, nothing sent
            $campaign->fill(['status' => 'FAILED', 'last_error' => mb_substr($blocked, 0, 500)])->save();

            return 'done';
        }
        // MOM 6: never more than the per-minute limit of the account (Settings `whatsapp.send_per_minute`)
        $allowance = $this->sendAllowance($campaign->account_code);
        if ($allowance === 0) {
            return 'wait';
        }
        $ids = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('status', 'PENDING')
            ->orderBy('id')->limit(max(1, min($allowance, (int) config('waba.send_batch_size', 50))))->pluck('id')->all();
        if ($ids === []) {
            $this->finish($campaign);

            return 'done';
        }
        // claim the rows with this run's token: a second worker (retry, restart, concurrent job) claims none of them
        $token = (string) Str::uuid();
        WabaCampaignRecipient::query()->whereIn('id', $ids)->where('status', 'PENDING')
            ->incrementEach(['attempts' => 1], ['status' => 'SENDING', 'claim_token' => $token, 'updated_at' => now()]);
        $batch = WabaCampaignRecipient::query()->where('claim_token', $token)->where('status', 'SENDING')->orderBy('id')->get();

        $outcome = 'more';
        foreach ($batch as $index => $recipient) {
            if ($outcome !== 'more') {
                $recipient->update(['status' => 'PENDING', 'claim_token' => null]);

                continue;
            }
            if ($this->optedOut($recipient->phone)) {
                $recipient->update(['status' => 'SKIPPED', 'error_code' => 'OPTED_OUT', 'error_message' => 'The contact opted out of WhatsApp (STOP / refused consent).']);

                continue;
            }
            if (WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('phone', $recipient->phone)->whereKeyNot($recipient->id)->whereNotNull('wa_message_id')->exists()) {
                $recipient->update(['status' => 'SKIPPED', 'error_code' => 'DUPLICATE', 'error_message' => 'This number already got the campaign.']);

                continue;
            }
            try {
                $components = $this->components($campaign, $recipient);
                RateLimiter::hit(self::rateKey($campaign->account_code), 60);
                $messageId = $this->api->sendTemplate($campaign->account, $recipient->phone, $campaign->template->name, $campaign->template->language, $components,
                    WabaCampaignRecipient::CALLBACK_PREFIX.$recipient->id);
                $recipient->update(['status' => 'SENT', 'wa_message_id' => $messageId, 'sent_at' => now(), 'error_code' => null, 'error_message' => null]);
                try {
                    // show it in the customer's inbox thread (resolved here: the inbox service depends on this one)
                    app(WabaInboxService::class)->recordCampaignSend($campaign, $recipient, $components, $messageId);
                } catch (\Throwable $e) {
                    report($e);   // the message went out; a logging failure must not mark it failed
                }
            } catch (MissingValueException $e) {
                $recipient->update(['status' => 'FAILED', 'error_code' => 'EMPTY_VALUE', 'error_message' => $e->getMessage(), 'failed_at' => now()]);
            } catch (WabaApiException $e) {
                if ($e->uncertain) {
                    // the request may have reached WhatsApp: never re-send blindly; the status webhook reconciles it
                    $recipient->update(['status' => 'UNCONFIRMED', 'error_code' => 'TIMEOUT', 'error_message' => mb_substr('No answer from WhatsApp in time; waiting for its delivery report before any re-send. '.$e->getMessage(), 0, 500)]);
                } elseif ($e->notSent) {
                    $recipient->update(['status' => 'PENDING', 'claim_token' => null]);
                    $outcome = 'retry';
                } elseif ($e->isRateLimit()) {
                    $recipient->update(['status' => 'PENDING', 'claim_token' => null]);
                    $outcome = 'retry';
                } elseif ($e->isAuthError()) {
                    $recipient->update(['status' => 'PENDING', 'claim_token' => null]);
                    $campaign->fill(['status' => 'FAILED', 'last_error' => mb_substr('API key rejected: '.$e->getMessage(), 0, 500)])->save();
                    $outcome = 'done';
                } else {
                    $recipient->update(['status' => 'FAILED', 'error_code' => (string) ($e->metaCode ?? 'ERROR'), 'error_message' => mb_substr($e->getMessage(), 0, 500), 'failed_at' => now()]);
                }
            }
        }
        $this->refreshCounts($campaign);
        if ($outcome === 'more' && ! WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('status', 'PENDING')->exists()) {
            $this->finish($campaign);

            return 'done';
        }

        return $outcome;
    }

    /** The per-minute sending limit of an account (Settings `whatsapp.send_per_minute`, MOM 6: 200–300; at least 1). */
    public function perMinuteLimit(): int
    {
        return max(1, (int) setting('whatsapp.send_per_minute', 250));
    }

    /** How many more campaign messages the account may send in the current minute. */
    public function sendAllowance(string $accountCode): int
    {
        return RateLimiter::remaining(self::rateKey($accountCode), $this->perMinuteLimit());
    }

    /** Seconds until the account may send again (0 when it can send now). */
    public function secondsUntilSendable(string $accountCode): int
    {
        return $this->sendAllowance($accountCode) > 0 ? 0 : max(1, RateLimiter::availableIn(self::rateKey($accountCode)));
    }

    /** The rate-limiter key of an account's campaign sends. */
    private static function rateKey(string $accountCode): string
    {
        return 'waba-send:'.$accountCode;
    }

    /**
     * Send the campaign's message to one number (not recorded), filled from the first contact's values.
     *
     * @throws WabaApiException|ValidationException
     */
    public function testSend(WabaCampaign $campaign, string $phone): string
    {
        $to = $this->parser->normalisePhone($phone);
        if ($to === null) {
            throw ValidationException::withMessages(['test_phone' => 'Enter a valid mobile number.']);
        }
        $problems = array_filter($this->problems($campaign), fn ($p) => ! str_starts_with($p, 'There are no contacts'));
        if ($problems) {
            throw ValidationException::withMessages(['test_phone' => implode(' ', $problems)]);
        }
        $sample = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->orderBy('id')->first()
            ?? new WabaCampaignRecipient(['phone' => $to, 'name' => null, 'data' => []]);
        $sample->phone = $to;
        try {
            $components = $this->components($campaign, $sample);
        } catch (MissingValueException $e) {
            throw ValidationException::withMessages(['test_phone' => $e->getMessage()]);
        }

        return $this->api->sendTemplate($campaign->account, $to, $campaign->template->name, $campaign->template->language, $components);
    }

    /**
     * Apply one delivery status from the webhook (sent / delivered / read / failed). Returns the code of the campaign touched (DEC-291: codes, not ids).
     *
     * @param  array<string, mixed>  $status  Meta's statuses[] entry
     */
    public function applyStatus(array $status): ?string
    {
        $recipient = WabaCampaignRecipient::query()->where('wa_message_id', (string) ($status['id'] ?? ''))->first()
            ?? $this->reconcile($status);
        if (! $recipient) {
            return null;
        }
        $new = strtoupper((string) ($status['status'] ?? ''));
        if (! isset(WabaCampaignRecipient::RANK[$new]) || $new === 'SKIPPED') {
            return null;
        }
        $at = isset($status['timestamp']) ? Carbon::createFromTimestamp((int) $status['timestamp'], config('app.timezone')) : now();
        $changes = [];
        if ($new === 'FAILED') {
            $error = (array) ($status['errors'][0] ?? []);
            $changes = ['status' => 'FAILED', 'failed_at' => $at, 'error_code' => (string) ($error['code'] ?? 'FAILED'),
                'error_message' => mb_substr((string) ($error['error_data']['details'] ?? $error['message'] ?? $error['title'] ?? 'Delivery failed'), 0, 500)];
        } elseif (WabaCampaignRecipient::RANK[$new] > (WabaCampaignRecipient::RANK[$recipient->status] ?? 0) && $recipient->status !== 'FAILED') {
            $changes['status'] = $new;
        }
        $column = ['SENT' => 'sent_at', 'DELIVERED' => 'delivered_at', 'READ' => 'read_at'][$new] ?? null;
        if ($column && ! $recipient->{$column}) {
            $changes[$column] = $at;
            if ($new === 'READ' && ! $recipient->delivered_at) {
                $changes['delivered_at'] = $at;
            }
        }
        if ($changes) {
            $recipient->update($changes);
        }

        return $recipient->campaign_code;
    }

    /**
     * A status for a message whose send answer was lost (timeout / worker died): Meta echoes our
     * biz_opaque_callback_data, so the recipient gets its message ID and is never sent twice.
     *
     * @param  array<string, mixed>  $status
     */
    private function reconcile(array $status): ?WabaCampaignRecipient
    {
        $tag = (string) ($status['biz_opaque_callback_data'] ?? '');
        $waId = (string) ($status['id'] ?? '');
        if ($waId === '' || ! str_starts_with($tag, WabaCampaignRecipient::CALLBACK_PREFIX)) {
            return null;
        }
        $recipient = WabaCampaignRecipient::query()->with('campaign.account', 'campaign.template')->whereNull('wa_message_id')
            ->whereIn('status', ['UNCONFIRMED', 'SENDING', 'FAILED'])->find((int) substr($tag, strlen(WabaCampaignRecipient::CALLBACK_PREFIX)));
        if (! $recipient) {
            return null;
        }
        $recipient->update(['wa_message_id' => $waId, 'status' => 'SENT', 'sent_at' => $recipient->sent_at ?? now(), 'error_code' => null, 'error_message' => null, 'failed_at' => null]);
        try {
            $campaign = $recipient->campaign;
            app(WabaInboxService::class)->recordCampaignSend($campaign, $recipient, $this->components($campaign, $recipient), $waId);
        } catch (\Throwable $e) {
            report($e);
        }

        return $recipient;
    }

    /**
     * Put the UNCONFIRMED contacts older than `waba.reconcile_minutes` back in the queue (a user's decision after the
     * wait: no delivery report came, so WhatsApp most likely never took them). Returns how many.
     */
    public function requeueUnconfirmed(WabaCampaign $campaign): int
    {
        if (in_array($campaign->status, ['CANCELLED', 'DRAFT', 'SCHEDULED'], true)) {
            throw ValidationException::withMessages(['campaign' => 'Only a running, completed or failed campaign can re-send unconfirmed contacts.']);
        }
        $n = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('status', 'UNCONFIRMED')->whereNull('wa_message_id')
            ->where('updated_at', '<', now()->subMinutes((int) config('waba.reconcile_minutes', 15)))
            ->update(['status' => 'PENDING', 'claim_token' => null, 'error_code' => null, 'error_message' => null, 'updated_at' => now()]);
        if ($n > 0) {
            $campaign->fill(['completed_at' => null])->save();
            $this->start($campaign);
        }

        return $n;
    }

    /**
     * MOM 4 (DEC-291): the customer answered — mark their newest sent campaign contact on this account as replied (once)
     * and refresh that campaign's counts. Returns the campaign code, or null when no sent campaign message matches.
     */
    public function markReplied(string $accountCode, string $phone, Carbon $at): ?string
    {
        $recipient = WabaCampaignRecipient::query()->where('phone', $phone)->whereNotNull('sent_at')->whereNull('replied_at')
            ->whereIn('campaign_code', WabaCampaign::query()->withTrashed()->where('account_code', $accountCode)->select('code'))
            ->orderByDesc('sent_at')->first();
        if (! $recipient) {
            return null;
        }
        $recipient->update(['replied_at' => $at]);
        if ($campaign = WabaCampaign::query()->where('code', $recipient->campaign_code)->first()) {
            $this->refreshCounts($campaign);
        }

        return $recipient->campaign_code;
    }

    /** MOM 4: keep on a campaign contact the enquiry (XENQ-{id}) its reply was linked to. */
    public function linkRecipientEnquiry(WabaCampaignRecipient $recipient, string $enquiryRef): void
    {
        $recipient->update(['enquiry_ref' => $enquiryRef]);
    }

    /** Recount the campaign's totals from its recipients. */
    public function refreshCounts(WabaCampaign $campaign): void
    {
        $by = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)
            ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);
        $campaign->fill([
            'total_count' => (int) $by->sum(),
            'sent_count' => $by->only(['SENT', 'DELIVERED', 'READ'])->sum(),
            'delivered_count' => $by->only(['DELIVERED', 'READ'])->sum(),
            'read_count' => (int) ($by['READ'] ?? 0),
            'replied_count' => WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->whereNotNull('replied_at')->count(),   // MOM 4
            'failed_count' => (int) ($by['FAILED'] ?? 0),
            'skipped_count' => (int) ($by['SKIPPED'] ?? 0),
        ])->save();
    }

    /**
     * The message components of one recipient: header (text variable or media), body variables, dynamic URL buttons.
     *
     * @return list<array<string, mixed>>
     *
     * @throws MissingValueException
     */
    public function components(WabaCampaign $campaign, WabaCampaignRecipient $recipient): array
    {
        $template = $campaign->template;
        $named = $template->parameter_format === 'NAMED';
        $components = [];

        if ($template->hasMediaHeader()) {
            $type = strtolower($template->header_type);
            $own = (string) (((array) $recipient->data)['_header_media_id'] ?? '');   // DEC-370: an event message's own photo
            $media = $own !== '' ? ['id' => $own] : ($campaign->header_media_id ? ['id' => $campaign->header_media_id] : ['link' => (string) $campaign->header_media_url]);
            if ($type === 'document') {
                $media['filename'] = $campaign->header_media_name ?: basename(parse_url((string) $campaign->header_media_url, PHP_URL_PATH) ?: 'document.pdf');
            }
            $components[] = ['type' => 'header', 'parameters' => [['type' => $type, $type => $media]]];
        }

        $groups = ['header' => [], 'body' => [], 'button' => []];
        foreach ($this->templates->placeholders($template) as $p) {
            [$group, $name] = explode('.', $p['key'], 2);
            $parameter = ['type' => 'text', 'text' => $this->value($campaign, $recipient, $p['key'], $p['label'])];
            if ($named && $group !== 'button') {
                $parameter['parameter_name'] = $name;
            }
            $groups[$group][$name] = $parameter;
        }
        if ($groups['header']) {
            $components[] = ['type' => 'header', 'parameters' => array_values($groups['header'])];
        }
        if ($groups['body']) {
            $components[] = ['type' => 'body', 'parameters' => array_values($groups['body'])];
        }
        foreach ($groups['button'] as $index => $parameter) {
            $components[] = ['type' => 'button', 'sub_type' => 'url', 'index' => (string) $index, 'parameters' => [$parameter]];
        }

        return $components;
    }

    /**
     * A first mapping guess: a column with the variable's name, else the next unused column, else the contact name
     * for the first body variable, else fixed text (the template's example).
     *
     * @param  list<string>  $columns
     * @return array<string, array{source: string, value: ?string, fallback: ?string}>
     */
    public function defaultMap(WabaTemplate $template, array $columns): array
    {
        $map = [];
        $free = $columns;
        $nameUsed = false;
        foreach ($this->templates->placeholders($template) as $p) {
            $var = explode('.', $p['key'], 2)[1];
            $match = collect($free)->first(fn ($c) => mb_strtolower($c) === mb_strtolower($var));
            if ($match === null && ! ctype_digit($var) && in_array(mb_strtolower($var), ['name', 'customer_name', 'first_name'], true) && ! $nameUsed) {
                $map[$p['key']] = ['source' => 'name', 'value' => null, 'fallback' => 'Customer'];
                $nameUsed = true;

                continue;
            }
            $match ??= $free[0] ?? null;
            if ($match !== null) {
                $map[$p['key']] = ['source' => 'column', 'value' => $match, 'fallback' => null];
                $free = array_values(array_diff($free, [$match]));
            } elseif (! $nameUsed && str_starts_with($p['key'], 'body.')) {
                $map[$p['key']] = ['source' => 'name', 'value' => null, 'fallback' => 'Customer'];
                $nameUsed = true;
            } else {
                $map[$p['key']] = ['source' => 'static', 'value' => (string) ($p['example'] ?? ''), 'fallback' => null];
            }
        }

        return $map;
    }

    /**
     * DEC-370: add one event message (booking confirmation, RC information …) to today's campaign of that event, account
     * and template — made on the first message of the day ("{label} · dd-mm-YYYY", source EVENT, the system user as
     * creator) — and send it now through the campaign engine (tracking, inbox thread and the per-minute limit apply).
     * `$data` holds the placeholder values by name; keys starting with `_` are internal: `_ref` (one message per ref and
     * event — a repeat returns null) and `_header_media_id` (this message's image header, uploaded to Meta).
     *
     *   app(WabaCampaignService::class)->eventRecipient('RC_INFORMATION', 'RC information', $account, $template,
     *       '919876543210', 'Ravi Kumar', ['_ref' => 'BOOKING:1042', 'registration' => 'RJ07 AB 1234']);
     *
     * @param  array<string, string>  $data
     */
    public function eventRecipient(string $event, string $label, WabaAccount $account, WabaTemplate $template, string $phone, string $name, array $data): ?WabaCampaignRecipient
    {
        $recipient = Cache::lock('waba-event-'.$event.'-'.$account->code, 30)->block(10, function () use ($event, $label, $account, $template, $phone, $name, $data): ?WabaCampaignRecipient {
            $ref = (string) ($data['_ref'] ?? '');
            $codes = WabaCampaign::withTrashed()->where('event_code', $event)->select('code');
            if ($ref !== '' && WabaCampaignRecipient::query()->whereIn('campaign_code', $codes)->where('data->_ref', $ref)->exists()) {
                return null;   // this booking already got this event's message
            }

            return DB::transaction(function () use ($event, $label, $account, $template, $phone, $name, $data): WabaCampaignRecipient {
                // today's campaign of the event; a customer with a second booking today goes into the next one
                // (a campaign holds a phone once)
                $today = WabaCampaign::query()->where('event_code', $event)->where('account_code', $account->code)
                    ->where('template_code', $template->code)->whereDate('created_at', now()->toDateString())->orderBy('id')->get();
                $campaign = $today->first(fn (WabaCampaign $c) => ! WabaCampaignRecipient::query()
                    ->where('campaign_code', $c->code)->where('phone', $phone)->exists());
                if ($campaign === null) {
                    $columns = array_values(array_filter(array_keys($data), fn ($k) => ! str_starts_with((string) $k, '_')));
                    $campaign = new WabaCampaign([
                        'code' => $this->nextCode(), 'account_code' => $account->code, 'template_code' => $template->code,
                        'name' => $label.' · '.now()->format('d-m-Y').($today->isEmpty() ? '' : ' ('.($today->count() + 1).')'),
                        'event_code' => $event, 'status' => 'DRAFT',
                        'contact_source' => WabaCampaign::SOURCE_EVENT, 'columns' => $columns,
                        'variable_map' => $this->defaultMap($template, $columns), 'total_count' => 0, 'invalid_count' => 0,
                    ]);
                    $campaign->created_by = config('app.system_user_id');   // sent by the system user (meeting 05-12)
                    $campaign->save();
                }
                $recipient = WabaCampaignRecipient::query()->create(['campaign_code' => $campaign->code, 'phone' => $phone,
                    'name' => mb_substr($name, 0, 150), 'data' => $data, 'status' => 'PENDING']);
                $campaign->increment('total_count');

                return $recipient;
            });
        });
        if ($recipient !== null) {
            $campaign = WabaCampaign::query()->where('code', $recipient->campaign_code)->firstOrFail();
            if ($campaign->status === 'RUNNING') {
                // BUG-346: the running job may already be finishing and end without this row: queue one more (the claim
                // tokens keep a row from going twice; finish() completes only when nothing is pending)
                WabaSendCampaignJob::dispatch($campaign->code);
            } else {
                $this->start($campaign);   // a finished campaign of the day runs again for the new message
            }
        }

        return $recipient;
    }

    /** Close a RUNNING campaign: rows stuck in SENDING (a worker died mid-send) are failed, counts refreshed. */
    private function finish(WabaCampaign $campaign): void
    {
        WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('status', 'SENDING')
            ->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => 'UNCONFIRMED', 'error_code' => 'INTERRUPTED', 'error_message' => 'Sending was interrupted; waiting for the delivery report before any re-send.']);
        $this->refreshCounts($campaign);
        // one statement: COMPLETED only while no row is PENDING / SENDING — a row added meanwhile (an event message,
        // BUG-346) keeps the campaign RUNNING for the job queued with it; otherwise another worker is still sending
        WabaCampaign::query()->whereKey($campaign->getKey())->where('status', 'RUNNING')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from((new WabaCampaignRecipient)->getTable())
                ->where('campaign_code', $campaign->code)->whereIn('status', ['PENDING', 'SENDING']))
            ->update(['status' => 'COMPLETED', 'completed_at' => now(), 'updated_at' => now()]);
    }

    /** One variable's text for a recipient: mapped value, else the fallback; Meta refuses empty values and line breaks. */
    private function value(WabaCampaign $campaign, WabaCampaignRecipient $recipient, string $key, string $label): string
    {
        $entry = (array) ($campaign->variable_map[$key] ?? []);
        $value = match ($entry['source'] ?? null) {
            'column' => (string) (((array) $recipient->data)[$entry['value'] ?? ''] ?? ''),
            'name' => (string) $recipient->name,
            'phone' => '+'.$recipient->phone,
            'static' => (string) ($entry['value'] ?? ''),
            default => '',
        };
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));
        if ($value === '') {
            $value = trim((string) ($entry['fallback'] ?? ''));
        }
        if ($value === '') {
            throw new MissingValueException('No value for '.$label.' (empty in the contact list and no fallback).');
        }

        return mb_substr($value, 0, 1000);
    }

    /** The next campaign code: WC + year + 6 digits (the highest stored number of the year + 1, deleted ones included). */
    private function nextCode(): string
    {
        $prefix = 'WC'.now()->format('Y');
        $last = WabaCampaign::withTrashed()->where('code', 'like', $prefix.'%')->orderByDesc('id')->value('code');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 6, '0', STR_PAD_LEFT);
    }
}
