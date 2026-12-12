<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Waba;

use App\Exceptions\Waba\WabaApiException;
use App\Http\Controllers\Controller;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaTemplate;
use App\Services\Sales\Enquiry\EnquiryAudienceService;
use App\Services\Waba\WabaCampaignService;
use App\Services\Waba\WabaTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Prologue\Alerts\Facades\Alert;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * WhatsApp → Campaigns (DEC-291, ported): a campaign from an Excel upload, pasted contacts or a saved enquiry filter
 * (preview first), template variable mapping, test, launch now / schedule, cancel, delivery follow-up and report.
 * Rows are addressed by code. Gate: `waba.wcam.mg`.
 */
class WabaCampaignController extends Controller
{
    /** Inject the campaign and template services. */
    public function __construct(
        private readonly WabaCampaignService $campaigns,
        private readonly WabaTemplateService $templates,
    ) {}

    /** The campaign list. */
    public function index(Request $request): View
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }
        $query = WabaCampaign::query()->with(['account', 'template'])->latest('id');
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
        if ($request->filled('purpose')) {   // DEC-368
            $query->where('purpose_code', (string) $request->input('purpose'));
        }
        if ($request->filled('q')) {
            $query->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->input('q')).'%');
        }

        return view('admin.waba.campaigns.index', ['title' => __('waba.titles.campaigns'), 'campaigns' => $query->paginate(25)->withQueryString(),
            'purposes' => WabaCampaign::purposes()]);
    }

    /** The new-campaign form: account, approved template, contacts (Excel, paste or a saved enquiry filter). */
    public function create(Request $request, EnquiryAudienceService $audience): View
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }
        $user = backpack_user();
        $accounts = WabaAccount::query()->where('is_active', true)->orderBy('name')->get();
        $templates = WabaTemplate::query()->whereIn('account_code', $accounts->pluck('code'))->where('status', 'APPROVED')->orderBy('name')->get();

        return view('admin.waba.campaigns.create', [
            'title' => __('waba.titles.campaign_new'),
            'accounts' => $accounts->mapWithKeys(fn (WabaAccount $a) => [$a->code => $a->label()])->all(),
            'templates' => $templates->map(fn (WabaTemplate $t) => [
                'code' => $t->code, 'account' => $t->account_code, 'name' => $t->name, 'language' => $t->language,
                'category' => $t->category, 'header_type' => $t->header_type, 'body' => $t->body_text,
                'variables' => array_column($this->templates->placeholders($t), 'label'),
            ])->values()->all(),
            'maxKb' => (int) config('waba.max_upload_kb', 10240),
            'purposes' => WabaCampaign::purposes(),   // DEC-368
            // saved filters of Sales → Enquiry Filter, by name: only for users who may read audiences
            'filters' => $audience->canSee($user) ? collect($audience->saved())->mapWithKeys(fn ($f) => [$f['name'] => $f['name']])->all() : null,
            // MOM 1: "Send WhatsApp" from the enquiry data filter opens this form with the filter chosen
            'presetFilter' => (string) $request->query('filter', ''),
        ]);
    }

    /** Create the draft campaign and its contacts, then open it for the mapping. */
    public function store(Request $request): RedirectResponse
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }
        $result = $this->campaigns->create($request->except('contacts_file'), $request->file('contacts_file'), backpack_user());
        $campaign = $result['campaign'];
        $note = number_format($campaign->total_count).' contact(s) added';
        if ($result['invalid'] || $result['duplicates']) {
            $note .= '; left out: '.count($result['invalid']).' invalid, '.$result['duplicates'].' duplicate';
            $samples = collect($result['invalid'])->take(5)->map(fn ($r) => 'row '.$r['line'].' "'.$r['value'].'" ('.$r['reason'].')')->implode(', ');
            if ($samples !== '') {
                $note .= ' — e.g. '.$samples;
            }
        }
        Alert::success(__('waba.flash.campaign_created', ['note' => $note]))->flash();

        return redirect()->route('waba.campaigns.show', $campaign->code);
    }

    /** What the contacts would give (counts, invalid numbers, duplicates, opt-outs, variables); nothing is saved. */
    public function previewContacts(Request $request): JsonResponse
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }

        return response()->json($this->campaigns->preview($request->except('contacts_file'), $request->file('contacts_file'), backpack_user()));
    }

    /** Re-queue the contacts whose send timed out without a delivery report within `waba.reconcile_minutes`. */
    public function requeue(string $code): RedirectResponse
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }
        $n = $this->campaigns->requeueUnconfirmed($this->find($code));
        Alert::success($n > 0
            ? __('waba.flash.campaign_requeued', ['count' => $n])
            : __('waba.flash.campaign_requeue_wait', ['minutes' => (int) config('waba.reconcile_minutes', 15)]))->flash();

        return redirect()->route('waba.campaigns.show', $code);
    }

    /** One campaign: setup (mapping, media), test, launch, progress and the recipients. */
    public function show(Request $request, string $code): View
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }
        $campaign = $this->find($code);
        $recipients = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->input('status')))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('phone', 'like', '%'.preg_replace('/\D/', '', (string) $request->input('q')).'%')
                ->orWhere('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->input('q')).'%')))
            ->orderBy('id')->paginate(50)->withQueryString();
        $first = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->orderBy('id')->first();
        // DEC-291 phase 3 (MOM 4): Fresh / Existing of each contact's enquiry, from the number's conversation
        $kinds = WabaConversation::query()->where('account_code', $campaign->account_code)
            ->whereIn('phone', $recipients->getCollection()->pluck('phone'))->pluck('link_kind', 'phone')->all();

        return view('admin.waba.campaigns.show', [
            'title' => $campaign->name,
            'campaign' => $campaign,
            'recipients' => $recipients,
            'placeholders' => $campaign->template ? $this->templates->placeholders($campaign->template) : [],
            'problems' => $campaign->canLaunch() ? $this->campaigns->problems($campaign) : [],
            'preview' => $this->preview($campaign, $first),
            'kinds' => $kinds,
        ]);
    }

    /** Save the variable mapping and header media (draft only). */
    public function setup(Request $request, string $code): RedirectResponse
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }
        $campaign = $this->find($code);
        // the form sends one choice per variable: "column:<header>", "name", "phone" or "static" (+ text, fallback)
        $map = [];
        foreach ((array) $request->input('map', []) as $key => $entry) {
            $choice = (string) ($entry['choice'] ?? '');
            $isColumn = str_starts_with($choice, 'column:');
            $map[str_replace(':', '.', (string) $key)] = [   // the form writes "body.1" as "body:1"
                'source' => $isColumn ? 'column' : $choice,
                'value' => $isColumn ? substr($choice, 7) : ($choice === 'static' ? (string) ($entry['text'] ?? '') : null),
                'fallback' => (string) ($entry['fallback'] ?? ''),
            ];
        }
        try {
            $this->campaigns->saveSetup($campaign, $map, $request->input('header_media_url'), $request->file('header_media_file'));
            Alert::success(__('waba.flash.campaign_setup_saved'))->flash();
        } catch (WabaApiException $e) {
            Alert::error(__('waba.flash.campaign_media_failed', ['error' => $e->getMessage()]))->flash();
        }

        return redirect()->route('waba.campaigns.show', $code);
    }

    /** Send the message to one number to check it (not counted in the campaign). */
    public function test(Request $request, string $code): RedirectResponse
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }
        try {
            $messageId = $this->campaigns->testSend($this->find($code), (string) $request->input('test_phone'));
            Alert::success(__('waba.flash.campaign_test_sent', ['id' => $messageId]))->flash();
        } catch (WabaApiException $e) {
            Alert::error(__('waba.flash.campaign_test_failed', ['error' => $e->getMessage()]))->flash();
        }

        return redirect()->route('waba.campaigns.show', $code)->withInput($request->only('test_phone'));
    }

    /** Launch now, or schedule for the chosen time. */
    public function launch(Request $request, string $code): RedirectResponse
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }
        $campaign = $this->find($code);
        $at = null;
        if ($request->input('mode') === 'schedule') {
            $request->validate(['scheduled_at' => ['required', 'date', 'after:now']], ['scheduled_at.after' => 'Pick a time in the future.'], ['scheduled_at' => 'schedule time']);
            $at = Carbon::parse((string) $request->input('scheduled_at'), config('app.timezone'));
        }
        $this->campaigns->launch($campaign, $at);
        Alert::success($campaign->status === 'SCHEDULED'
            ? __('waba.flash.campaign_scheduled', ['at' => site_datetime($campaign->scheduled_at)])
            : __('waba.flash.campaign_started'))->flash();

        return redirect()->route('waba.campaigns.show', $code);
    }

    /** Stop a scheduled / running campaign. */
    public function cancel(string $code): RedirectResponse
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }
        $this->campaigns->cancel($this->find($code));
        Alert::success(__('waba.flash.campaign_cancelled'))->flash();

        return redirect()->route('waba.campaigns.show', $code);
    }

    /** Delete a campaign that is not scheduled or running. */
    public function destroy(string $code): RedirectResponse
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }
        $campaign = $this->find($code);
        $this->campaigns->delete($campaign);
        Alert::success(__('waba.flash.campaign_deleted', ['name' => $campaign->name]))->flash();

        return redirect()->route('waba.campaigns.index');
    }

    /** Delivery report: every recipient with status, message ID, times, reply, enquiry and error, as CSV. */
    public function report(string $code): StreamedResponse
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }
        $campaign = $this->find($code);
        $file = 'waba-campaign-'.$campaign->code.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($campaign) {
            $out = fopen('php://output', 'w');
            $columns = (array) $campaign->columns;
            fputcsv($out, array_merge(['Phone', 'Name'], $columns, ['Status', 'Message ID', 'Sent at', 'Delivered at', 'Read at', 'Replied at', 'Enquiry', 'Error code', 'Error']), ',', '"', '');
            WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->orderBy('id')
                ->chunkById(1000, function ($rows) use ($out, $columns) {
                    foreach ($rows as $r) {
                        $data = (array) $r->data;
                        fputcsv($out, array_merge(
                            ['+'.$r->phone, $r->name],
                            array_map(fn ($c) => $data[$c] ?? '', $columns),
                            [$r->status, $r->wa_message_id, $r->sent_at?->format('Y-m-d H:i:s'), $r->delivered_at?->format('Y-m-d H:i:s'),
                                $r->read_at?->format('Y-m-d H:i:s'), $r->replied_at?->format('Y-m-d H:i:s'), $r->enquiry_ref, $r->error_code, $r->error_message],
                        ), ',', '"', '');
                    }
                });
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv']);
    }

    /** A sample contact file: Phone, Name and two variable columns. */
    public function sample(): StreamedResponse
    {
        if (! backpack_user()->can('waba.wcam.mg')) {
            abort(403, 'You do not have permission to manage WhatsApp campaigns.');
        }

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            foreach ([['Phone', 'Name', 'Model', 'Offer'], ['9876543210', 'Amit Jain', 'Thar Roxx', 'Rs 25,000 off'], ['919812345678', 'Neha Sharma', 'XUV 3XO', 'Free accessories']] as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, 'waba-contacts-sample.csv', ['Content-Type' => 'text/csv']);
    }

    /** The campaign of a code (with account and template), or 404. */
    private function find(string $code): WabaCampaign
    {
        return WabaCampaign::query()->with(['account', 'template'])->where('code', $code)->firstOrFail();
    }

    /** The body as the first contact would get it (variables filled; missing ones left as {{n}}). */
    private function preview(WabaCampaign $campaign, ?WabaCampaignRecipient $first): ?string
    {
        $template = $campaign->template;
        if (! $template || ! $first) {
            return null;
        }
        try {
            $components = $this->campaigns->components($campaign, $first);
        } catch (\Throwable) {
            return $template->body_text;
        }
        $body = collect($components)->firstWhere('type', 'body');
        $text = $template->body_text;
        foreach ($this->templates->variables($template->body_text) as $i => $var) {
            $value = $body['parameters'][$i]['text'] ?? null;
            if ($value !== null) {
                $text = (string) preg_replace_callback('/\{\{\s*'.preg_quote($var, '/').'\s*\}\}/', fn () => $value, $text);
            }
        }

        return $text;
    }
}
