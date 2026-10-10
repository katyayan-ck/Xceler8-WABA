<?php

namespace App\Http\Controllers\Admin\Utils\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\Comms\MyCommunicationsService;
use Illuminate\View\View;

/**
 * My communications (owner 04-10, DEC-102): the signed-in user's own Inbox / Outbox, one tab per channel. Every signed-in
 * user may open it — it only ever reads their own items (`MyCommunicationsService`).
 */
class MyCommunicationsController extends Controller
{
    /** Inject the services this controller uses. */
    public function __construct(private readonly MyCommunicationsService $comms) {}

    /** `GET admin/utils/my-communications/{box?}/{channel?}` — box inbox | outbox; channel per `CHANNELS`. */
    public function index(string $box = 'inbox', ?string $channel = null): View
    {
        $channels = $this->comms->channels();
        $box = isset($channels[$box]) ? $box : 'inbox';
        $channel = $channel !== null && $this->comms->isValid($box, $channel) ? $channel : array_key_first($channels[$box]);
        $userId = (int) backpack_user()->id;

        return view('admin.utils.platform.my-communications.index', [
            'title' => 'My communications',
            'box' => $box,
            'channel' => $channel,
            'channels' => $channels,
            'rows' => $this->comms->page($userId, $box, $channel),
            'counts' => $this->comms->counts($userId),
        ]);
    }
}
