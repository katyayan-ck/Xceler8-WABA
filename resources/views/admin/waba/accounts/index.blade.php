@extends(backpack_view('blank'))

@section('title', $title)

{{-- WABA → WhatsApp Accounts: the WhatsApp Business accounts. The API key is never shown, only its last 4 characters. --}}
@section('content')
<div class="container-xl">
    <x-ui.page-header :title="$title" pretitle="WhatsApp · Marketing">
        <a href="{{ route('waba.accounts.create') }}" class="btn btn-primary btn-sm"><i class="la la-plus me-1"></i>Add account</a>
    </x-ui.page-header>
    @include('admin.waba._partials.errors')

    <div class="card">
        <div class="table-responsive">
            <table class="table table-vcenter card-table table-sm">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Phone No.</th>
                        <th>API</th>
                        <th>Phone ID</th>
                        <th>WABA ID</th>
                        <th>API key</th>
                        <th>Checked</th>
                        <th class="text-end">Templates</th>
                        <th class="text-end">Campaigns</th>
                        <th>Status</th>
                        <th class="w-1"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($accounts as $a)
                        <tr>
                            <td class="fw-semibold">{{ $a->name }}</td>
                            <td>{{ $a->display_phone }}</td>
                            <td><span class="badge {{ $a->usesJscoretech() ? 'bg-azure-lt' : 'bg-blue-lt' }}">{{ $a->usesJscoretech() ? 'JS Coretech' : 'Meta' }}</span></td>
                            <td class="waba-mono">{{ $a->phone_number_id ?: '—' }}</td>
                            <td class="waba-mono">{{ $a->waba_id ?: '—' }}</td>
                            <td class="waba-mono">{{ $a->maskedToken() }}</td>
                            <td>
                                @if ($a->last_verified_at)
                                    <div>{{ $a->verified_name ?? '—' }}</div>
                                    <div class="small text-body-secondary">quality {{ $a->quality_rating ?? 'n/a' }} · checked {{ $a->last_verified_at->diffForHumans() }}</div>
                                @else
                                    <span class="text-body-secondary small">not checked yet</span>
                                @endif
                            </td>
                            <td class="text-end"><a href="{{ route('waba.templates.index', ['account' => $a->code]) }}">{{ $a->templates_count }}</a></td>
                            <td class="text-end">{{ $a->campaigns_count }}</td>
                            <td><span class="badge bg-{{ $a->is_active ? 'success' : 'secondary' }}-lt">{{ $a->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td>
                                <div class="xl-row-actions">
                                    <form method="POST" action="{{ route('waba.accounts.verify', $a->code) }}" class="waba-inline-form">
                                        @csrf
                                        <x-ui.row-action action="approve" type="submit" tip="Test the connection: calls Meta with the phone ID and API key" />
                                    </form>
                                    <x-ui.row-action action="edit" :href="route('waba.accounts.edit', $a->code)" tip="Edit the account" />
                                    <form method="POST" action="{{ route('waba.accounts.destroy', $a->code) }}" class="waba-inline-form"
                                          onsubmit="return confirm(@js('Delete the WABA account '.$a->name.'? Its templates and campaigns stay for the record.'))">
                                        @csrf @method('DELETE')
                                        <x-ui.row-action action="delete" type="submit" tip="Delete the account" />
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center text-body-secondary py-5">
                                <i class="la la-whatsapp fs-1 d-block mb-2"></i>
                                No WABA account yet. <a href="{{ route('waba.accounts.create') }}">Add the first one</a>: you need the phone number ID,
                                WABA ID and a permanent API key from Meta (WhatsApp Manager → API Setup).
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-body small">
            <div class="fw-semibold mb-1"><i class="la la-plug me-1"></i>Webhook (delivery and read receipts, template approvals, STOP replies)</div>
            In the Meta app → WhatsApp → Configuration, set the callback URL to
            <code>{{ route('api.waba.webhook') }}</code> with the verify token from <code>WABA_WEBHOOK_VERIFY_TOKEN</code> in <code>.env</code>, and subscribe to
            <code>messages</code> and <code>message_template_status_update</code>. The URL must be public (https), so it won't work from localhost without a tunnel.
        </div>
    </div>
</div>
@endsection

@include('admin.waba._partials.styles')
