<?php

namespace App\Http\Controllers\Admin\Utils\Platform;

use App\Http\Controllers\Controller;
use App\Models\Comms\CommCall;
use App\Models\Comms\CommOutbox;
use App\Models\Comms\CommSandbox;
use App\Models\Utilities\Docs\Document;
use App\Services\KeywordValueService;
use App\Services\Platform\Comms\ContactService;
use App\Services\Platform\Comms\EmailService;
use App\Services\Platform\Comms\OutboxService;
use App\Services\Platform\Comms\TelephonyService;
use App\Support\Result;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Prologue\Alerts\Facades\Alert;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Comms operations: outbox + sandbox viewer with resend (utl.comm.vw / utl.comm.send), call log + click-to-call +
 * dispositions (utl.comm.call). The WhatsApp inbox is WhatsApp → Inbox of the WABA module (DEC-292).
 */
class CommsController extends Controller
{
    /** Inject the services this controller uses. */
    public function __construct(
        private readonly OutboxService $outbox,
        private readonly TelephonyService $telephony,
        private readonly ContactService $contacts,
    ) {}

    // ── Outbox ──────────────────────────────────────────────────────────

    /** The message outbox (and the sandbox tab) with filters (needs `utl.comm.vw`). */
    public function outbox(Request $request): View
    {
        $this->gate('utl.comm.vw');
        $filters = $request->only(['channel', 'status', 'template', 'person', 'ref_type', 'ref_id', 'q']);
        $tab = $request->query('tab') === 'sandbox' ? 'sandbox' : 'outbox';

        return view('admin.utils.platform.comms.outbox', [
            'title' => 'Outbox', 'tab' => $tab, 'filters' => $filters, 'stats' => $this->outbox->stats(),
            'rows' => $tab === 'outbox' ? $this->outbox->search($filters) : null,
            'sandbox' => $tab === 'sandbox' ? CommSandbox::query()->toBase()->latest('id')->paginate(30)->withQueryString() : null,
            'contacts' => $this->contacts,
        ]);
    }

    /** One outbox row with its envelope (contacts masked unless the user may send; needs `utl.comm.vw`). */
    public function outboxShow(int $id): View
    {
        $this->gate('utl.comm.vw');
        $row = CommOutbox::query()->with('actor')->findOrFail($id);

        return view('admin.utils.platform.comms.outbox-show', [
            'title' => "Outbox #{$id}", 'row' => $row, 'contacts' => $this->contacts,
            'copies' => CommOutbox::query()->where('parent_outbox_id', $row->parent_outbox_id ?? $row->id)->orWhere('id', $row->parent_outbox_id)->orderBy('id')->get(['id', 'status', 'driver', 'created_at']),
            'sandbox' => CommSandbox::query()->where('outbox_id', $row->id)->toBase()->first(),
        ]);
    }

    /** Queue an outbox row again (needs `utl.comm.send`). */
    public function resend(int $id): RedirectResponse
    {
        $this->gate('utl.comm.send');
        $result = $this->outbox->resend($id, backpack_user()->id);
        if (! $result->ok) {
            Alert::error($result->message)->flash();

            return back();
        }
        Alert::success(__('utils.flash.queued_again', ['id' => $result->get('outbox_id')]))->flash();

        return redirect()->route('utils.comms.outbox.show', $result->get('outbox_id'));
    }

    /** `<x-email.send-panel>` posts here (EML-10). */
    public function sendEmail(Request $request, EmailService $email): RedirectResponse
    {
        $this->gate('utl.comm.send');
        $data = $request->validate([
            'template' => 'required|string|max:120', 'to' => 'required|string|max:1000', 'cc' => 'nullable|string|max:1000', 'bcc' => 'nullable|string|max:1000',
            'from' => 'nullable|string|max:150', 'vars_json' => 'nullable|string|max:10000', 'attach' => 'nullable|array', 'attach.*' => 'integer',
            'ref_type' => 'nullable|string|max:30', 'ref_id' => 'nullable|integer',
        ]);
        $split = fn (?string $s) => array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $s))));
        $result = $email->send([
            'template' => $data['template'], 'to' => $split($data['to']), 'cc' => $split($data['cc'] ?? ''), 'bcc' => $split($data['bcc'] ?? ''),
            'from' => $data['from'] ?: 'default', 'vars' => (array) json_decode((string) ($data['vars_json'] ?? '{}'), true),
            'attach' => $data['attach'] ?? [], 'ref_type' => $data['ref_type'] ?? null, 'ref_id' => $data['ref_id'] ?? null,
        ]);

        return $this->respond($result, 'Email queued (#'.($result->get('outbox_id') ?? '?').').');
    }

    // ── Calls ───────────────────────────────────────────────────────────

    /** The call log (own calls only without `utl.comm.vw`; needs `utl.comm.call`). */
    public function calls(Request $request): View
    {
        $this->gate('utl.comm.call');
        $filters = $request->only(['person', 'status', 'from', 'to', 'ref_type', 'ref_id', 'call']);
        if (! backpack_user()->can('utl.comm.vw')) {
            $filters['agent'] = backpack_user()->id;
        }

        return view('admin.utils.platform.comms.calls', [
            'title' => 'Call log', 'filters' => $filters, 'calls' => $this->telephony->calls($filters),
            'dispositions' => KeywordValueService::getEnum('CALL_DISPOSITION'), 'telephony' => $this->telephony,
        ]);
    }

    /** Start a click-to-call to a number, optionally for a record (needs `utl.comm.call`). */
    public function dial(Request $request): JsonResponse|RedirectResponse
    {
        $this->gate('utl.comm.call');
        $data = $request->validate(['to' => 'required|string|max:50', 'ref_type' => 'nullable|string|max:30', 'ref_id' => 'nullable|integer']);
        $result = $this->telephony->dial(backpack_user()->id, $data['to'], ! empty($data['ref_type']) ? ['type' => $data['ref_type'], 'id' => (int) $data['ref_id']] : null);

        return $request->expectsJson() ? response()->json($result->toArray(), $result->ok ? 200 : 422) : $this->respond($result, 'Calling '.($result->get('to_masked') ?? '').' — your phone rings first.');
    }

    /** Record the outcome (disposition) of a call the user may see (needs `utl.comm.call`). */
    public function dispose(Request $request, int $callId): RedirectResponse
    {
        $this->gate('utl.comm.call');
        $call = CommCall::query()->findOrFail($callId);
        abort_unless($call->chatCanView(backpack_user()->id), 403);
        $data = $request->validate(['disposition' => 'required|string|max:30', 'remark' => 'nullable|string|max:500']);

        return $this->respond($this->telephony->dispose($callId, $data['disposition'], $data['remark'] ?? null, backpack_user()->id), 'Disposition saved.');
    }

    /** Play (inline) — everyone who may see the call; download only with utl.comm.recording_download (TEL-09). */
    public function recording(Request $request, int $callId): BinaryFileResponse
    {
        $this->gate('utl.comm.call');
        $result = $this->telephony->recording($callId, backpack_user()->id);
        abort_unless($result->ok, 403, $result->message);
        $download = $request->boolean('download');
        abort_if($download && ! $result->get('can_download'), 403, 'Recording download needs utl.comm.recording_download.');
        $media = Document::query()->findOrFail($result->get('id'))->media()->firstOrFail();

        return $download ? response()->download($media->getPath(), $media->file_name) : response()->file($media->getPath(), ['Content-Type' => $media->mime_type, 'Content-Disposition' => 'inline']);
    }

    private function respond(Result $result, string $success): RedirectResponse
    {
        $result->ok ? Alert::success($success)->flash() : Alert::error($result->message)->flash();

        return back();
    }

    private function gate(string $permission): void
    {
        if (! backpack_user()->can($permission)) {
            abort(403);
        }
    }
}
