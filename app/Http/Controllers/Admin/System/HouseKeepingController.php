<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\System;

use App\Http\Controllers\Controller;
use App\Jobs\Platform\BackupJob;
use App\Jobs\Platform\SystemResetJob;
use App\Services\System\BackupService;
use App\Services\System\HouseKeepingService;
use App\Services\System\SystemResetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * System → House-keeping (DEC-192 / DEC-191): superadmin only — the whitelisted Artisan commands of HouseKeepingService
 * (one button each, JSON output) and the database backups (list, back up now, download, restore). Backups and restores
 * run on the queue (BackupJob); a large restore is best run with `php artisan backup:restore`. The system reset card
 * (DEC-216 / D-13): two confirmations — the typed phrase `RESET <database>` and the superadmin's own password — then
 * SystemResetJob on the queue; never on the production site (`SystemResetService::screenBlockedReason()`).
 */
class HouseKeepingController extends Controller
{
    /** Inject the house-keeping and backup services. */
    public function __construct(
        private readonly HouseKeepingService $housekeeping,
        private readonly BackupService $backups,
    ) {}

    /** The command buttons by group, and the backups. */
    public function index(): View
    {
        $this->superadmin();

        $reset = app(SystemResetService::class);

        return view('admin.system.house-keeping.index', ['groups' => $this->housekeeping->groups(), 'backups' => $this->backups->list(),
            'resetBlocked' => $reset->screenBlockedReason(), 'resetPhrase' => $reset->phrase()]);
    }

    /** Run one whitelisted command; JSON {ok, message, data: {command, exit, seconds, output}}. */
    public function run(string $command): JsonResponse
    {
        $this->superadmin();
        $result = $this->housekeeping->run($command, backpack_user());

        return response()->json(['ok' => $result->ok, 'message' => $result->message, 'data' => $result->data], $result->ok ? 200 : 422);
    }

    /** Queue a manual backup. */
    public function backup(): JsonResponse
    {
        $this->superadmin();
        BackupJob::dispatch((int) backpack_user()->getKey());

        return response()->json(['ok' => true, 'message' => __('system.backup.queued')]);
    }

    /** Download a listed backup. */
    public function download(Request $request): BinaryFileResponse
    {
        $this->superadmin();
        $file = $this->backups->find((string) $request->query('id', ''));
        abort_if($file === null, 404);

        return response()->download($file);
    }

    /** Queue the restore of a listed backup — needs the word RESTORE typed (a safety backup is taken first). */
    public function restore(Request $request): JsonResponse
    {
        $this->superadmin();
        $data = $request->validate(['id' => ['required', 'string', 'max:200'], 'confirm' => ['required', 'in:RESTORE']], [
            'confirm.in' => __('system.backup.confirm_word'),
        ]);
        if ($this->backups->find($data['id']) === null) {
            return response()->json(['ok' => false, 'message' => __('system.backup.not_found')], 404);
        }
        BackupJob::dispatch((int) backpack_user()->getKey(), $data['id']);

        return response()->json(['ok' => true, 'message' => __('system.backup.restore_queued', ['id' => $data['id']])]);
    }

    /**
     * DEC-216 / D-13: queue the system reset (backup first, IAM catalogue and superadmins kept, then the seed unless
     * unticked). Level 1: the typed phrase; level 2: the superadmin's own password. Refused on the production site.
     */
    public function reset(Request $request, SystemResetService $reset): JsonResponse
    {
        $this->superadmin();
        if ($blocked = $reset->screenBlockedReason()) {
            return response()->json(['ok' => false, 'message' => $blocked], 403);
        }
        $data = $request->validate(['confirm' => ['required', 'string', 'max:100'], 'password' => ['required', 'string', 'max:200'], 'seed' => ['nullable', 'boolean']]);
        if (trim($data['confirm']) !== $reset->phrase()) {
            return response()->json(['ok' => false, 'message' => __('system.reset.phrase', ['phrase' => $reset->phrase()])], 422);
        }
        if (! Hash::check($data['password'], (string) backpack_user()->getAuthPassword())) {
            return response()->json(['ok' => false, 'message' => __('system.reset.password')], 422);
        }
        SystemResetJob::dispatch((int) backpack_user()->getKey(), $reset->phrase(), (bool) ($data['seed'] ?? true));

        return response()->json(['ok' => true, 'message' => __('system.reset.queued')]);
    }

    /** Only a superadmin may use this screen. */
    private function superadmin(): void
    {
        if (! backpack_user()->isSuperAdmin()) {
            abort(403, 'Only a superadmin can use house-keeping.');
        }
    }
}
