<?php

namespace App\Http\Controllers\Admin\Account;

use App\Http\Controllers\Controller;
use App\Services\IAM\WebSessionService;
use App\Support\Result;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * My account → Security → Sessions & devices (to-do S9, DEC-107): sign out one browser, one app device, or everything
 * except this browser. No module permission — every action works on backpack_user()'s own sessions only.
 */
class SessionController extends Controller
{
    /** Inject the services this controller uses. */
    public function __construct(private readonly WebSessionService $sessions) {}

    /** Sign out one of the user's other browsers. */
    public function destroy(Request $request, int $session): RedirectResponse
    {
        $user = backpack_user();
        abort_unless($user, 403);

        return $this->back($this->sessions->signOutBrowser($user, $session, $request));
    }

    /** Sign out one of the user's mobile-app devices. */
    public function destroyDevice(int $device): RedirectResponse
    {
        $user = backpack_user();
        abort_unless($user, 403);

        return $this->back($this->sessions->signOutDevice($user, $device));
    }

    /** Sign out every other browser and every app device; this browser stays signed in. */
    public function destroyOthers(Request $request): RedirectResponse
    {
        $user = backpack_user();
        abort_unless($user, 403);

        return $this->back($this->sessions->signOutEverywhereElse($user, $request));
    }

    /** Back to the Security tab with the result's message. */
    private function back(Result $result): RedirectResponse
    {
        $result->ok ? \Alert::success($result->message)->flash() : \Alert::warning($result->message)->flash();

        return redirect()->route('backpack.account.info', ['tab' => 'security']);
    }
}
