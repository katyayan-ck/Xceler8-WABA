<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Sales;

use App\Exceptions\Waba\WabaApiException;
use App\Http\Controllers\Controller;
use App\Services\Sales\Chat\RecordChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * DEC-319: the floating chat window of the sales record pages (enquiry, OTF, quotation, booking). The layout mounts the
 * WhatsApp bubble (`admin.partials.record-chat`); opening it loads this window body (WhatsApp + Internal Chat tabs) and
 * reloads it after each send. Access: the record's own rule and its enquiry team (`RecordChatService::canOpen()`).
 * DEC-357: the first template is sent from the window (`start`), and the bubble's unread count refreshes (`unread`).
 */
class RecordChatController extends Controller
{
    /** Inject the record-chat service. */
    public function __construct(private readonly RecordChatService $chats) {}

    /** The window body of one record (HTML), or 404 when the user may not open it. */
    public function panel(string $type, int $id): Response
    {
        $panel = $this->chats->panel(backpack_user(), $type, $id);
        abort_if($panel === null, 404);

        return response()->view('admin.sales.chat._panel', ['panel' => $panel]);
    }

    /**
     * DEC-357 / DEC-360: what this user has not seen, for the bubble's badge — `{unread, whatsapp, team, mentions}` — or
     * 404 when the user may not open the record's chat.
     */
    public function unread(string $type, int $id): JsonResponse
    {
        $counts = $this->chats->unread(backpack_user(), $type, $id);
        abort_if($counts === null, 404);

        return response()->json(['unread' => $counts['total'], 'whatsapp' => $counts['whatsapp'], 'team' => $counts['team'], 'mentions' => $counts['mentions']]);
    }

    /** DEC-360: this user has seen a tab (`tab` = WA / TEAM) of the record's chat — `{ok}`, or 404 when not allowed. */
    public function seen(Request $request, string $type, int $id): JsonResponse
    {
        abort_unless($this->chats->markSeen(backpack_user(), $type, $id, (string) $request->input('tab')), 404);

        return response()->json(['ok' => true]);
    }

    /**
     * DEC-357 (to-do 1.126): start the customer's WhatsApp chat with its first template, from the window. JSON
     * `{ok, code}`; a template / mobile problem answers 422, a refusal by WhatsApp 502.
     */
    public function start(Request $request, string $type, int $id): JsonResponse
    {
        if (! backpack_user()->can('waba.winb.mg')) {
            abort(403, 'You do not have permission to use the WhatsApp inbox.');
        }
        $values = [];
        foreach ((array) $request->input('values', []) as $key => $value) {
            $values[str_replace(':', '.', (string) $key)] = (string) $value;   // the form writes "body.1" as "body:1"
        }
        try {
            $conversation = $this->chats->start(backpack_user(), $type, $id, (string) $request->input('account_code'),
                (string) $request->input('template_code'), $values, $request->file('header_file'));
        } catch (WabaApiException $e) {
            return response()->json(['message' => __('waba.flash.inbox_template_refused', ['error' => $e->getMessage()])], 502);
        }

        return response()->json(['ok' => true, 'code' => $conversation->code]);
    }
}
