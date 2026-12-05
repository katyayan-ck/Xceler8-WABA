{{--
    "Login As" in the top-right user menu (DEC-117 follow-up, owner 06-10):
    - while switched → "Return to my account";
    - a superadmin (feature on) → "Login as…", opening a dialog with a searchable user picker + reason.
    The dialog is pushed once to the page's script stack (the user menu can render in two places).
--}}
@php($xlImpersonation = app(\App\Services\IAM\ImpersonationService::class))
@if (request()->attributes->has('impersonation'))
    <form method="POST" action="{{ route('iam.impersonation.stop') }}" class="m-0">
        @csrf
        <button type="submit" class="dropdown-item text-danger">
            <i class="la la-undo dropdown-item-icon" aria-hidden="true"></i> {{ __('iam.impersonation.return') }}
        </button>
    </form>
@elseif (backpack_user()?->isSuperAdmin() && $xlImpersonation->enabled())
    <a href="#" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#xl-login-as-picker">
        <i class="la la-user-secret dropdown-item-icon" aria-hidden="true"></i> {{ __('iam.impersonation.menu') }}
    </a>

    @once
        @push('after_scripts')
            <div class="modal fade" id="xl-login-as-picker" tabindex="-1" aria-labelledby="xl-login-as-picker-title" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="{{ route('iam.impersonation.start-picked') }}" class="modal-content">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title" id="xl-login-as-picker-title">{{ __('iam.impersonation.start') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label for="xl-login-as-user" class="form-label">{{ __('iam.impersonation.pick_user') }}</label>
                                <x-ui.select name="user_id" id="xl-login-as-user" :source="route('iam.impersonation.users')"
                                             :placeholder="__('iam.impersonation.pick_placeholder')" required />
                            </div>
                            <label for="xl-login-as-picker-reason" class="form-label">{{ __('iam.impersonation.reason') }}</label>
                            <textarea id="xl-login-as-picker-reason" name="reason" class="form-control" rows="2" required minlength="5" maxlength="200"></textarea>
                            <a href="{{ route('utils.help.show', 'iam/login-as') }}" target="_blank" rel="noopener" class="small d-inline-block mt-2">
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
        @endpush
    @endonce
@endif
