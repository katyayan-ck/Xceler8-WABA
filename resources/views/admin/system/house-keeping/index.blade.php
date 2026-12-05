@extends(backpack_view('blank'))

@section('title', 'House-keeping')

{{-- System → House-keeping (DEC-192): whitelisted Artisan commands, superadmin only; every run is in the audit log. --}}
@section('content')
<div class="container-fluid">
    <x-ui.page-header title="House-keeping" pretitle="System" />

    <div class="alert alert-info">
        Each button runs one fixed command on this server and shows its output below. Every run is recorded in
        <a href="{{ route('system.audit-log.index') }}">System → Audit log</a>.
    </div>

    <div class="row g-3">
        @foreach ($groups as $group => $commands)
            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header"><h3 class="card-title">{{ $group }}</h3></div>
                    <div class="list-group list-group-flush">
                        @foreach ($commands as $key => $command)
                            <div class="list-group-item d-flex align-items-center gap-2">
                                <div class="flex-fill">
                                    <div class="fw-medium">{{ $command['label'] }}</div>
                                    <div class="small text-body-secondary">{{ $command['hint'] }} <code>{{ $command['command'] }}</code></div>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-primary" data-hk-run="{{ route('system.house-keeping.run', $key) }}"
                                    data-hk-label="{{ $command['label'] }}" @if ($command['confirm']) data-hk-confirm="1" @endif
                                    aria-label="Run: {{ $command['label'] }}">Run</button>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- DEC-191: database backups (6-hourly / weekly / fortnightly / monthly + on demand); run on the queue --}}
    <div class="card mt-3">
        <div class="card-header">
            <h3 class="card-title">Database backups</h3>
            <div class="card-actions">
                <button type="button" class="btn btn-sm btn-primary" data-hk-backup="{{ route('system.house-keeping.backup') }}">Back up now</button>
            </div>
        </div>
        <div class="card-body small text-body-secondary">
            Taken every 6 hours, weekly, fortnightly and monthly; older ones are removed by the retention rules. A restore
            replaces the whole database (a safety backup is taken first) and runs in the background — for a large database
            run <code>php artisan backup:restore &lt;backup&gt;</code> on the server instead.
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-vcenter card-table mb-0">
                <thead><tr><th>Backup</th><th>Kind</th><th>Taken</th><th class="text-end">Size</th><th></th></tr></thead>
                <tbody>
                    @forelse ($backups as $backup)
                        <tr>
                            <td><code>{{ basename($backup['file']) }}</code></td>
                            <td><span class="badge bg-blue-lt">{{ $backup['tier'] }}</span></td>
                            <td>@sitedatetime($backup['at'])</td>
                            <td class="text-end">{{ $backup['human'] }}</td>
                            <td class="text-end">
                                {!! \App\Support\Ui\RowAction::group(
                                    \App\Support\Ui\RowAction::link('download', route('system.house-keeping.download', ['id' => $backup['id']])),
                                    \App\Support\Ui\RowAction::button('restore', ['data-hk-restore' => $backup['id']]),
                                ) !!}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-body-secondary py-3">No backups yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- DEC-216 / D-13: system reset — two confirmations, queued, never on the production site --}}
    <div class="card mt-3 border-danger" id="hk-reset-card">
        <div class="card-header"><h3 class="card-title text-danger">Reset the system</h3></div>
        <div class="card-body">
            <p class="small text-body-secondary">
                Empties every table except the access catalogue, the importer settings and the superadmin accounts, after a
                <strong>pre-reset backup</strong> (it stops if the backup fails), then seeds the master data from the source
                workbooks. It runs on the queue and takes the site into maintenance while it works. The same as
                <code>php artisan system:reset</code>.
            </p>
            @if ($resetBlocked)
                <div class="alert alert-secondary mb-0" role="status">{{ $resetBlocked }}</div>
            @else
                <form id="hk-reset-form" class="row g-2 align-items-end" autocomplete="off">
                    <div class="col-md-5">
                        <label for="hk-reset-confirm" class="form-label">1. Type <code>{{ $resetPhrase }}</code></label>
                        <input type="text" id="hk-reset-confirm" name="confirm" class="form-control" required autocomplete="off">
                    </div>
                    <div class="col-md-4">
                        <label for="hk-reset-password" class="form-label">2. Your password</label>
                        <input type="password" id="hk-reset-password" name="password" class="form-control" required autocomplete="current-password">
                    </div>
                    <div class="col-md-3">
                        <div class="form-check mb-2">
                            <input type="checkbox" class="form-check-input" id="hk-reset-seed" name="seed" value="1" checked>
                            <label class="form-check-label" for="hk-reset-seed">Seed the master data after</label>
                        </div>
                        <button type="submit" class="btn btn-danger w-100">Reset the system</button>
                    </div>
                </form>
            @endif
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header"><h3 class="card-title" id="hk-title">Output</h3></div>
        <pre class="mb-0 p-3 small xl-scroll-y xl-terminal" id="hk-output" aria-live="polite">Run a command to see its output here.</pre>
    </div>
</div>
@endsection

@push('after_scripts')
<script>
(function () {
    const out = document.getElementById('hk-output');
    const title = document.getElementById('hk-title');
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const post = (url, body) => fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify(body || {}),
    }).then((r) => r.json().catch(() => ({ ok: false, message: 'HTTP ' + r.status })));
    const say = (res) => window.XL && XL.notify ? XL.notify(res.message || (res.errors ? Object.values(res.errors)[0][0] : 'Done'), res.ok ? 'success' : 'error') : null;

    // DEC-191: back up now / restore (both queued)
    document.addEventListener('click', function (e) {
        const backup = e.target.closest('[data-hk-backup]');
        if (backup) {
            backup.disabled = true;
            post(backup.dataset.hkBackup).then(say).finally(() => { backup.disabled = false; });
            return;
        }
        const restore = e.target.closest('[data-hk-restore]');
        if (restore) {
            const word = window.prompt('Restore ' + restore.dataset.hkRestore + '?\nThis replaces the whole database. Type RESTORE to confirm.');
            if (word === null) return;
            post(@json(route('system.house-keeping.restore')), { id: restore.dataset.hkRestore, confirm: word }).then(say);
        }
    });

    // DEC-216 / D-13: the reset — the phrase and the password are both checked on the server too
    document.getElementById('hk-reset-form')?.addEventListener('submit', function (e) {
        e.preventDefault();
        const f = e.target;
        if (!window.confirm('This empties the database @json($resetPhrase ?? '') and seeds it again. Continue?')) return;
        post(@json(route('system.house-keeping.reset')), {
            confirm: f.confirm.value, password: f.password.value, seed: f.seed.checked,
        }).then(function (res) { say(res); if (res.ok) { f.reset(); } });
    });

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-hk-run]');
        if (!btn) return;
        const label = btn.dataset.hkLabel;
        if (btn.dataset.hkConfirm && !window.confirm(label + ' — are you sure?')) return;

        btn.disabled = true;
        title.textContent = label + ' — running…';
        out.textContent = '';
        fetch(btn.dataset.hkRun, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' } })
            .then((r) => r.json().catch(() => ({ ok: false, message: 'HTTP ' + r.status })))
            .then(function (res) {
                const d = res.data || {};
                title.textContent = res.message || label;
                out.textContent = '$ php artisan ' + (d.command || '') + '\n\n' + (d.output || '') + '\n\nexit ' + (d.exit ?? '?') + ' · ' + (d.seconds ?? '?') + ' s';
                if (window.XL && XL.notify) XL.notify(res.message || label, res.ok ? 'success' : 'error');
            })
            .catch(function () {
                title.textContent = label + ' — failed';
                out.textContent = 'The request failed — check the connection and try again.';
            })
            .finally(function () { btn.disabled = false; });
    });
})();
</script>
@endpush
