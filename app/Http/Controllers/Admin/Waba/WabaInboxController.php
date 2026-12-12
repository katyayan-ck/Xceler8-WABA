<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Waba;

use App\Exceptions\Waba\WabaApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use App\Services\OrgService;
use App\Services\Platform\Comms\Drivers\WhatsApp\WhatsAppCloudDriver;
use App\Services\Sales\Enquiry\EnquiryTeamAccessService;
use App\Services\Vehicle\VehicleService;
use App\Services\Waba\WabaContactParser;
use App\Services\Waba\WabaEnquiryLinkService;
use App\Services\Waba\WabaInboxService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Prologue\Alerts\Facades\Alert;

/**
 * WhatsApp → Inbox (DEC-291, ported; replaces the Comms WhatsApp inbox): the conversations (one per account + customer
 * number) — read, reply with text inside the 24-hour window or with an approved template any time, send files, start
 * a chat. Internal notes are the conversation's platform Chat thread (entity `WA_CHAT`), not a separate chat.
 * Conversations are addressed by code. Gate: `waba.winb.mg`; DEC-317: a user lists and opens only the conversations of
 * their team's enquiries, unowned enquiries and unlinked numbers (`EnquiryTeamAccessService::scopeConversations()`).
 */
class WabaInboxController extends Controller
{
    /** Messages shown when a conversation opens (newest). */
    private const THREAD_LIMIT = 200;

    /** Inject the inbox service (the only writer of conversations and messages) and the team rule (DEC-317). */
    public function __construct(private readonly WabaInboxService $inbox, private readonly EnquiryTeamAccessService $access) {}

    /** The inbox: conversation list, and the open conversation (if any). */
    public function index(Request $request, ?string $code = null): View
    {
        if (! backpack_user()->can('waba.winb.mg')) {
            abort(403, 'You do not have permission to use the WhatsApp inbox.');
        }
        // ?c= is the conversation row id in Chat / Notify links (the platform entity URL `waba/inbox?c={id}`)
        if ($code === null && ctype_digit((string) $request->query('c'))) {
            $code = $this->access->scopeConversations(WabaConversation::query(), backpack_user())->whereKey((int) $request->query('c'))->value('code');
        }
        $conversation = $code ? $this->find($code) : null;
        if ($conversation) {
            $this->inbox->markRead($conversation);
        }
        $messages = $conversation
            ? WabaMessage::query()->with('campaign:id,code,name')->where('conversation_code', $conversation->code)->orderByDesc('id')->limit(self::THREAD_LIMIT)->get()->reverse()->values()
            : collect();

        return view('admin.waba.inbox.index', [
            'title' => __('waba.titles.inbox'),
            'conversations' => $this->listQuery($request)->limit(200)->get(),
            'tab' => $this->tab($request),
            'tabCounts' => $this->inbox->tabCounts($this->filteredQuery($request)),   // DEC-333
            'conversation' => $conversation,
            'messages' => $messages,
            'templates' => $conversation ? $this->inbox->templateOptions($conversation->account_code) : [],
            'accounts' => WabaAccount::query()->orderBy('name')->get()->mapWithKeys(fn (WabaAccount $a) => [$a->code => $a->label()])->all(),
            'activeAccounts' => WabaAccount::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (WabaAccount $a) => [$a->code => $a->label()])->all(),
            'limit' => self::THREAD_LIMIT,
            // DEC-359: the quick-enquiry pop-up of a chat without an enquiry (WhatsApp Replies)
            'quickEnquiry' => $conversation && blank($conversation->enquiry_ref) ? [
                'segments' => app(VehicleService::class)->segmentOptions()->pluck('name', 'code')->all(),
                'consultants' => OrgService::teamOptions(),
            ] : null,
        ]);
    }

    /** The conversation list as HTML (polled every few seconds). */
    public function list(Request $request): Response
    {
        if (! backpack_user()->can('waba.winb.mg')) {
            abort(403, 'You do not have permission to use the WhatsApp inbox.');
        }

        return response()->view('admin.waba.inbox._list', [
            'conversations' => $this->listQuery($request)->limit(200)->get(),
            'activeCode' => (string) $request->input('active'),
            'tabCounts' => $this->inbox->tabCounts($this->filteredQuery($request)),   // DEC-333: the tab badges refresh with the list
        ]);
    }

    /** New messages of a conversation after `after` (message row id) as HTML, plus the window state (polled). */
    public function messages(Request $request, string $code): JsonResponse
    {
        if (! backpack_user()->can('waba.winb.mg')) {
            abort(403, 'You do not have permission to use the WhatsApp inbox.');
        }
        $conversation = $this->find($code);
        $after = (int) $request->input('after');
        $new = WabaMessage::query()->with('campaign:id,code,name')->where('conversation_code', $conversation->code)->where('id', '>', $after)->orderBy('id')->limit(100)->get();
        // statuses of the recent outbound messages (ticks)
        $statuses = WabaMessage::query()->where('conversation_code', $conversation->code)->where('direction', 'OUT')->where('id', '<=', $after)
            ->orderByDesc('id')->limit(50)->pluck('status', 'id');
        if ($new->where('direction', 'IN')->isNotEmpty()) {
            $this->inbox->markRead($conversation);
        }

        return response()->json([
            'html' => view('admin.waba.inbox._messages', ['messages' => $new])->render(),
            'last_id' => (int) ($new->last()->id ?? $after),
            'statuses' => $statuses,
            'window_open' => $conversation->windowOpen(),
            'window_ends' => $conversation->windowEndsAt() ? site_datetime($conversation->windowEndsAt()) : null,
        ]);
    }

    /** Reply with free text (24-hour window). JSON for the record pages' chat window (DEC-319). */
    public function reply(Request $request, string $code): RedirectResponse|JsonResponse
    {
        if (! backpack_user()->can('waba.winb.mg')) {
            abort(403, 'You do not have permission to use the WhatsApp inbox.');
        }
        try {
            $this->inbox->sendText($this->find($code), (string) $request->input('text'), backpack_user()->id);
        } catch (WabaApiException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('waba.flash.inbox_message_refused', ['error' => $e->getMessage()])], 502);
            }
            Alert::error(__('waba.flash.inbox_message_refused', ['error' => $e->getMessage()]))->flash();

            return redirect()->route('waba.inbox.show', $code)->withInput();
        }
        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('waba.inbox.show', $code);
    }

    /** Send an approved template (any time; the only way to write first or after 24 h). JSON for the chat window (DEC-319). */
    public function template(Request $request, string $code): RedirectResponse|JsonResponse
    {
        if (! backpack_user()->can('waba.winb.mg')) {
            abort(403, 'You do not have permission to use the WhatsApp inbox.');
        }
        $values = [];
        foreach ((array) $request->input('values', []) as $key => $value) {
            $values[str_replace(':', '.', (string) $key)] = (string) $value;   // the form writes "body.1" as "body:1"
        }
        $json = $request->expectsJson();
        try {
            $this->inbox->sendTemplate($this->find($code), (string) $request->input('template_code'), $values, backpack_user()->id, $request->file('header_file'));
        } catch (WabaApiException $e) {
            if ($json) {
                return response()->json(['message' => __('waba.flash.inbox_template_refused', ['error' => $e->getMessage()])], 502);
            }
            Alert::error(__('waba.flash.inbox_template_refused', ['error' => $e->getMessage()]))->flash();

            return redirect()->route('waba.inbox.show', $code)->withInput();
        }
        if ($json) {
            return response()->json(['ok' => true]);
        }
        Alert::success(__('waba.flash.inbox_template_sent'))->flash();

        return redirect()->route('waba.inbox.show', $code);
    }

    /** Send an image or a document with an optional caption (24-hour window). JSON for the chat window (DEC-357). */
    public function attach(Request $request, string $code): RedirectResponse|JsonResponse
    {
        if (! backpack_user()->can('waba.winb.mg')) {
            abort(403, 'You do not have permission to use the WhatsApp inbox.');
        }
        $file = $request->file('file') ?? throw ValidationException::withMessages(['file' => 'Choose an image or a document.']);
        try {
            $this->inbox->sendMedia($this->find($code), $file, $request->input('caption'), backpack_user()->id);
        } catch (WabaApiException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('waba.flash.inbox_file_refused', ['error' => $e->getMessage()])], 502);
            }
            Alert::error(__('waba.flash.inbox_file_refused', ['error' => $e->getMessage()]))->flash();
        }
        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('waba.inbox.show', $code);
    }

    /**
     * DEC-359 (to-do 1.129): the quick enquiry of the WhatsApp Replies screen — open an enquiry for a chat that has none
     * and link the chat to it (`WabaEnquiryLinkService::openEnquiry()`).
     */
    public function enquiry(Request $request, string $code, WabaEnquiryLinkService $links): RedirectResponse
    {
        if (! backpack_user()->can('waba.winb.mg')) {
            abort(403, 'You do not have permission to use the WhatsApp inbox.');
        }
        $conversation = $this->find($code);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'segment_code' => ['nullable', 'string', 'max:20'],
            'consultant' => ['nullable', 'integer'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);
        // the picker offers users (OrgService::teamOptions); the enquiry stores the consultant's employee code
        $data['consultant'] = filled($data['consultant'] ?? null) ? User::query()->whereKey((int) $data['consultant'])->value('emp_code') : null;
        $enquiry = $links->openEnquiry($conversation, $data, backpack_user());
        $conversation->refresh();
        Alert::success(__($conversation->link_kind === 'EXISTING' ? 'waba.flash.inbox_enquiry_existing' : 'waba.flash.inbox_enquiry_opened',
            ['ref' => $conversation->enquiry_ref ?? '#'.$enquiry->id]))->flash();

        return redirect()->route('waba.inbox.show', $code);
    }

    /** Start (or open) the chat with a number on an account; the first message must be a template. JSON for the chat window (DEC-319). */
    public function start(Request $request, WabaContactParser $parser): RedirectResponse|JsonResponse
    {
        if (! backpack_user()->can('waba.winb.mg')) {
            abort(403, 'You do not have permission to use the WhatsApp inbox.');
        }
        $account = WabaAccount::query()->where('is_active', true)->where('code', (string) $request->input('account_code'))->first();
        $phone = $parser->normalisePhone((string) $request->input('phone'));
        if (! $account || $phone === null) {
            throw ValidationException::withMessages(['phone' => $account ? 'Enter a valid mobile number.' : 'Pick an active WhatsApp account.']);
        }
        $conversation = $this->inbox->conversation($account, $phone, trim((string) $request->input('name')) ?: null);
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'code' => $conversation->code]);
        }

        return redirect()->route('waba.inbox.show', $conversation->code);
    }

    /** A received photo / video / audio / document, fetched from WhatsApp (message row id). */
    public function media(int $messageId, WhatsAppCloudDriver $api): Response
    {
        if (! backpack_user()->can('waba.winb.mg')) {
            abort(403, 'You do not have permission to use the WhatsApp inbox.');
        }
        $message = WabaMessage::query()->with('conversation.account')->findOrFail($messageId);
        abort_unless($message->media_id && $message->conversation?->account, 404);
        $this->find((string) $message->conversation_code);   // DEC-317: 404 for another team's conversation
        try {
            $file = $api->downloadMedia($message->conversation->account, $message->media_id);
        } catch (WabaApiException $e) {
            abort(502, $e->getMessage());
        }
        $name = $message->media_name ?: 'whatsapp-'.$message->type.'-'.$message->id;
        $inline = str_starts_with($file['mime'], 'image/') || str_starts_with($file['mime'], 'video/') || str_starts_with($file['mime'], 'audio/') || $file['mime'] === 'application/pdf';

        return response($file['content'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.addcslashes($name, '"\\').'"',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /** The conversation of a code (with its account), or 404 — also when it belongs to another team (DEC-317). */
    private function find(string $code): WabaConversation
    {
        return $this->access->scopeConversations(WabaConversation::query(), backpack_user())->with('account')->where('code', $code)->firstOrFail();
    }

    /**
     * The conversations the user may see (DEC-317), narrowed by the account and the search box — the base of the list and of
     * the tab counts (DEC-333).
     *
     * @return Builder<WabaConversation>
     */
    private function filteredQuery(Request $request): Builder
    {
        $q = trim((string) $request->input('q'));
        $digits = (string) preg_replace('/\D/', '', $q);

        return $this->access->scopeConversations(WabaConversation::query(), backpack_user())
            ->when($request->filled('account'), fn ($w) => $w->where('account_code', (string) $request->input('account')))
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%')
                ->when($digits !== '', fn ($w) => $w->orWhere('phone', 'like', '%'.$digits.'%'))));
    }

    /** The inbox tab of the request (DEC-333); the old `unread=1` switch still opens the Unread tab. */
    private function tab(Request $request): string
    {
        $tab = (string) $request->input('tab', $request->boolean('unread') ? 'unread' : 'all');

        return in_array($tab, WabaInboxService::TABS, true) ? $tab : 'all';
    }

    /** @return Builder<WabaConversation> */
    private function listQuery(Request $request): Builder
    {
        $query = $this->inbox->applyTab($this->filteredQuery($request)->with('account:id,code,name'), $this->tab($request));
        if ($request->input('sort') === 'expiry' && $this->tab($request) === 'open') {
            return $query->orderBy('last_inbound_at')->orderBy('id');   // DEC-371: the reply window closing soonest first
        }

        return $query->orderByDesc('last_message_at')->orderByDesc('id');
    }
}
