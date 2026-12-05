<?php

namespace App\Http\Controllers\Admin\System;

use App\Http\Controllers\Controller;
use App\Services\IAM\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * System → Audit log (to-do S14, DEC-108): who changed which master, user or setting, old → new. Read-only; needs
 * `sys.audt.vw`. Tab `records` = model audits, tab `settings` = Settings changes by key.
 */
class AuditLogController extends Controller
{
    /** Inject the services this controller uses. */
    public function __construct(private readonly AuditLogService $log) {}

    /** The filtered, paginated audit list. */
    public function index(Request $request): View
    {
        if (! backpack_user()->can('sys.audt.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view the audit log.');
        }

        $types = $this->log->types();
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['records', 'settings'])],
            'type' => ['nullable', Rule::in(array_keys($types))],
            'id' => ['nullable', 'string', 'max:64'],
            'key' => ['nullable', 'string', 'max:120'],
            'user' => ['nullable', 'integer'],
            'event' => ['nullable', Rule::in(['created', 'updated', 'deleted', 'restored'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $tab = $filters['tab'] ?? 'records';

        return view('admin.system.audit-log.index', [
            'title' => 'Audit log',
            'tab' => $tab,
            'filters' => $filters,
            'rows' => $tab === 'settings' ? $this->log->settings($filters) : $this->log->records($filters),
            'types' => $types,
            'users' => $this->log->userOptions(),
        ]);
    }
}
