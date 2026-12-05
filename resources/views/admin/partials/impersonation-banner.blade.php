{{--
    "Login As" (DEC-117): shown on every admin page while a superadmin works as another user. Set on the request by
    ApplyImpersonation; nothing renders otherwise. Shows the username, never person_code (BUG-206: it may hold PAN /
    Aadhaar).
--}}
@php($xlImpersonation = request()->attributes->get('impersonation'))
@if ($xlImpersonation)
    <div class="xl-impersonation-banner alert alert-danger rounded-0 border-0 mb-0 py-2 d-print-none" role="alert" aria-live="polite">
        <div class="container-fluid d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <i class="la la-user-secret me-1" aria-hidden="true"></i>
                <strong>{{ __('iam.impersonation.banner', [
                    'name' => $xlImpersonation['target']->display_name.' ('.$xlImpersonation['target']->username.')',
                    'since' => $xlImpersonation['started_at']->format('H:i'),
                    'reason' => $xlImpersonation['reason'],
                ]) }}</strong>
            </div>
            <form method="POST" action="{{ route('iam.impersonation.stop') }}" class="m-0">
                @csrf
                <button type="submit" class="btn btn-sm btn-light">
                    <i class="la la-undo me-1" aria-hidden="true"></i>{{ __('iam.impersonation.return') }}
                </button>
            </form>
        </div>
    </div>
@endif
