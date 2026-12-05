{{--
    "Login as" (DEC-117) on the user view page: a button + a reason dialog, for superadmins only and only when
    ImpersonationService would allow it. The user list's "Login as" links here with #login-as, which opens the dialog.
    Needs $user.
--}}
@php($xlLoginAsRefusal = backpack_user() ? app(\App\Services\IAM\ImpersonationService::class)->refusal(backpack_user(), $user) : 'not_superadmin')
@if ($xlLoginAsRefusal === null)
    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#xl-login-as-modal">
        <i class="la la-user-secret" aria-hidden="true"></i> {{ __('iam.impersonation.button') }}
    </button>

    @push('after_scripts')
        <div class="modal fade" id="xl-login-as-modal" tabindex="-1" aria-labelledby="xl-login-as-title" aria-hidden="true">
            <div class="modal-dialog">
                <form method="POST" action="{{ route('iam.impersonation.start', $user->id) }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="xl-login-as-title">{{ __('iam.impersonation.start') }}: {{ $user->display_name }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <label for="xl-login-as-reason" class="form-label">{{ __('iam.impersonation.reason') }}</label>
                        <textarea id="xl-login-as-reason" name="reason" class="form-control" rows="2" required minlength="5" maxlength="200"></textarea>
                        <div class="form-text">{{ __('iam.impersonation.started', ['name' => $user->display_name]) }}</div>
                        <a href="{{ route('utils.help.show', 'iam/login-as') }}" target="_blank" rel="noopener" class="small">
                            <i class="la la-question-circle" aria-hidden="true"></i> {{ __('iam.impersonation.help') }}
                        </a>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">{{ __('iam.impersonation.start') }}</button>
                    </div>
                </form>
            </div>
        </div>
        <script>
            // opened from the user list's "Login as" link (#login-as)
            document.addEventListener('DOMContentLoaded', function () {
                var opener = document.querySelector('[data-bs-target="#xl-login-as-modal"]');
                if (location.hash === '#login-as' && opener) {
                    opener.click();
                }
            });
        </script>
    @endpush
@endif
