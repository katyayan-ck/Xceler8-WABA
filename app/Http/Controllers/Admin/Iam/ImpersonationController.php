<?php

namespace App\Http\Controllers\Admin\Iam;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\IAM\ImpersonationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Login As" (DEC-117): a superadmin switches to another user's access and scope, and returns. Superadmin role only
 * (owner 06-10); every rule lives in `ImpersonationService`.
 */
class ImpersonationController extends Controller
{
    /** Inject the impersonation service. */
    public function __construct(private readonly ImpersonationService $impersonation) {}

    /** Switch to the user (superadmin only; a reason is required) and open the dashboard. */
    public function start(Request $request, int $user): RedirectResponse
    {
        if (! backpack_user()->isSuperAdmin()) {
            abort(403, __('iam.impersonation.not_superadmin'));
        }
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:200']]);
        $target = User::query()->findOrFail($user);

        $result = $this->impersonation->start(backpack_user(), $target, $data['reason'], url()->previous());

        return $result->ok
            ? redirect(backpack_url('dashboard'))->with('success', $result->message)
            : back()->with('error', $result->message);
    }

    /** Start from the user-menu picker (the user arrives as `user_id`); same rules as start(). */
    public function startPicked(Request $request): RedirectResponse
    {
        if (! backpack_user()->isSuperAdmin()) {
            abort(403, __('iam.impersonation.not_superadmin'));
        }
        $data = $request->validate(['user_id' => ['required', 'integer']]);

        return $this->start($request, (int) $data['user_id']);
    }

    /** Select2 search for the user-menu picker: users the superadmin may log in as (superadmin only). */
    public function users(Request $request): JsonResponse
    {
        if (! backpack_user()->isSuperAdmin()) {
            abort(403, __('iam.impersonation.not_superadmin'));
        }

        return response()->json(['results' => $this->impersonation->candidates(backpack_user(), (string) $request->query('q', ''))]);
    }

    /** Return to the superadmin's own account (allowed only while switched). */
    public function stop(): RedirectResponse
    {
        if (! $this->impersonation->isActive()) {
            return redirect(backpack_url('dashboard'));
        }
        $result = $this->impersonation->stop('stop');
        $back = $result->data['return_url'] ?? null;

        return redirect($back ?: backpack_url('dashboard'))->with('success', $result->message);
    }
}
