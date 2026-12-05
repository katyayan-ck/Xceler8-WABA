<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Sales;

use App\Http\Controllers\Controller;
use App\Services\Sales\Chat\RecordChatService;
use Illuminate\Http\Response;

/**
 * DEC-319: the floating chat window of the sales record pages (enquiry, OTF, quotation, booking). The layout mounts the
 * WhatsApp bubble (`admin.partials.record-chat`); opening it loads this window body (WhatsApp + Internal tabs) and
 * reloads it after each send. Access: the record's own rule and its enquiry team (`RecordChatService::canOpen()`).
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
}
