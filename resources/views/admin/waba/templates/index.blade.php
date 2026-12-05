@extends(backpack_view('blank'))

@section('title', $title)

{{-- WABA → Templates: every template, with account / status / name filters; "Sync from WhatsApp" imports the WABA's templates. --}}
@section('content')
<div class="container-xl">
    <x-ui.page-header :title="$title" pretitle="WhatsApp · Marketing">
        <form method="POST" action="{{ route('waba.templates.sync') }}" class="waba-inline-form">
            @csrf
            @if (request('account'))<input type="hidden" name="account" value="{{ request('account') }}">@endif
            <button type="submit" class="btn btn-outline-primary btn-sm"><i class="la la-sync me-1"></i>Sync from WhatsApp</button>
        </form>
        <a href="{{ route('waba.templates.create') }}" class="btn btn-primary btn-sm"><i class="la la-plus me-1"></i>New template</a>
    </x-ui.page-header>
    @include('admin.waba._partials.errors')

    <div class="card">
        <div class="card-header">
            <form method="GET" class="xl-toolbar w-100">
                <x-ui.select name="account" :options="$accounts" :selected="request('account')" placeholder="All accounts" />
                <x-ui.select name="status" :options="array_combine(\App\Models\Waba\WabaTemplate::STATUSES, \App\Models\Waba\WabaTemplate::STATUSES)" :selected="request('status')" placeholder="All statuses" />
                <input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Template name…">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="la la-filter me-1"></i>Filter</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table table-sm">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Account</th>
                        <th>Language</th>
                        <th>Category</th>
                        <th>Header</th>
                        <th>Body</th>
                        <th>Status</th>
                        <th>Updated</th>
                        <th class="w-1"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($templates as $t)
                        <tr>
                            <td class="fw-semibold waba-mono"><a href="{{ route('waba.templates.show', $t->code) }}">{{ $t->name }}</a></td>
                            <td>{{ $t->account?->name ?? '—' }}</td>
                            <td>{{ $t->language }}</td>
                            <td>{{ ucfirst(strtolower($t->category)) }}</td>
                            <td>{{ $t->header_type === 'NONE' ? '—' : ucfirst(strtolower($t->header_type)) }}</td>
                            <td class="text-truncate small waba-max-col">{{ \Illuminate\Support\Str::limit($t->body_text, 90) }}</td>
                            <td>
                                <span class="badge bg-{{ $t->statusTone() }}-lt">{{ $t->status }}</span>
                                @if ($t->rejection_reason)<div class="small text-danger">{{ $t->rejection_reason }}</div>@endif
                            </td>
                            <td class="small text-body-secondary">{{ $t->updated_at?->diffForHumans() }}</td>
                            <td>
                                <div class="xl-row-actions">
                                    <x-ui.row-action action="view" :href="route('waba.templates.show', $t->code)" tip="Open the template" />
                                    @if ($t->isEditable())
                                        <x-ui.row-action action="edit" :href="route('waba.templates.edit', $t->code)" tip="Edit the template" />
                                        <form method="POST" action="{{ route('waba.templates.submit', $t->code) }}" class="waba-inline-form">
                                            @csrf
                                            <x-ui.row-action action="send" type="submit" tip="Submit to Meta for approval" />
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('waba.templates.destroy', $t->code) }}" class="waba-inline-form"
                                          onsubmit="return confirm(@js('Delete the template '.$t->name.' ('.$t->language.') here and at Meta? Meta blocks the name for 30 days.'))">
                                        @csrf @method('DELETE')
                                        <x-ui.row-action action="delete" type="submit" tip="Delete here and at Meta" />
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-body-secondary py-5">
                                No templates. <a href="{{ route('waba.templates.create') }}">Create one</a>, or use <strong>Sync from WhatsApp</strong> to import the ones already in WhatsApp Manager.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($templates->hasPages())
            <div class="card-footer">{{ $templates->links() }}</div>
        @endif
    </div>
</div>
@endsection

@include('admin.waba._partials.styles')
