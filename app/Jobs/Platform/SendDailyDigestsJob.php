<?php

declare(strict_types=1);

namespace App\Jobs\Platform;

use App\Models\CRM\Enquiry;
use App\Models\Module\Booking\Booking;
use App\Models\User;
use App\Models\Utilities\Docs\Document;
use App\Models\Utilities\Task\Task;
use App\Models\Utilities\Task\TaskPerson;
use App\Services\Platform\Notify\BusinessNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Daily, 08:30 (DEC-214, FRS 21 §6): one morning digest per person and kind — follow-ups due or overdue (S3), tasks due
 * or overdue (Y5), documents expiring within 7 days (Y3), bookings pending (status 8) for more than 3 days (S11). In-app
 * only (`BusinessNotifier::digest`, idempotent per day); runs without a user's data scope (jobs never depend on one).
 */
class SendDailyDigestsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    /** Days a booking may stay pending before its consultant is reminded. */
    public const PENDING_DAYS = 3;

    /** Run the four digests. */
    public function handle(BusinessNotifier $notifier): void
    {
        $this->followups($notifier);
        $this->tasks($notifier);
        $this->documents($notifier);
        $this->pendingBookings($notifier);
    }

    /** S3 — open enquiries whose next planned follow-up is today or earlier, per consultant. */
    private function followups(BusinessNotifier $notifier): void
    {
        $rows = Enquiry::withoutDataScope()->whereNotNull('x8_sc_code')->where('next_planned_followup_date', '<=', now()->endOfDay())
            ->where(fn ($q) => $q->whereNull('stage')->orWhereNotIn('stage', ['Lost', 'Dropped', 'Delivered']))
            ->selectRaw('x8_sc_code, COUNT(*) AS due, SUM(next_planned_followup_date < ?) AS overdue', [now()->startOfDay()])
            ->groupBy('x8_sc_code')->get();
        foreach ($rows as $row) {
            foreach ($this->users((string) $row->getAttribute('x8_sc_code')) as $userId) {
                $notifier->digest($userId, 'followups', (int) $row->getAttribute('due'), (int) $row->getAttribute('overdue').' of them overdue. Open your enquiry lists.');
            }
        }
    }

    /** Y5 — open tasks whose deadline is today or earlier, per assignee. */
    private function tasks(BusinessNotifier $notifier): void
    {
        $due = Task::query()->where('status', '!=', 'CLOSED')->whereNotNull('deadline')->where('deadline', '<=', now()->endOfDay())->pluck('id');
        if ($due->isEmpty()) {
            return;
        }
        $perUser = TaskPerson::query()->whereIn('task_id', $due)->where('role', 'ASSIGNEE')->selectRaw('user_id, COUNT(*) AS n')->groupBy('user_id')->pluck('n', 'user_id');
        foreach ($perUser as $userId => $n) {
            $notifier->digest((int) $userId, 'tasks', (int) $n, 'Open My tasks.');
        }
    }

    /** Y3 — documents expiring within 7 days, to whoever uploaded / owns them. */
    private function documents(BusinessNotifier $notifier): void
    {
        $rows = Document::query()->whereNotNull('expiry_date')->whereBetween('expiry_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->selectRaw('COALESCE(owner_id, created_by) AS uid, COUNT(*) AS n')->groupByRaw('COALESCE(owner_id, created_by)')->get();
        foreach ($rows as $row) {
            if ($row->getAttribute('uid')) {
                $notifier->digest((int) $row->getAttribute('uid'), 'documents', (int) $row->getAttribute('n'), 'Renew them before they expire (My Docs).');
            }
        }
    }

    /** S11 — bookings pending (status 8) for more than PENDING_DAYS days, per consultant. */
    private function pendingBookings(BusinessNotifier $notifier): void
    {
        $rows = Booking::withoutDataScope()->where('status', '8')->whereNotNull('consultant')
            ->where('booking_date', '<', now()->subDays(self::PENDING_DAYS)->toDateString())
            ->selectRaw('consultant, COUNT(*) AS n')->groupBy('consultant')->get();
        foreach ($rows as $row) {
            foreach ($this->users((string) $row->getAttribute('consultant')) as $userId) {
                $notifier->digest($userId, 'pending_bookings', (int) $row->getAttribute('n'), 'Complete their KYC / DMS / OTF details (Booking → Pending).');
            }
        }
    }

    /** @return list<int> active users of an owner code (user id, employee code, person code or username) */
    private function users(string $code): array
    {
        return User::query()->where('is_active', true)
            ->where(fn ($q) => $q->where('emp_code', $code)->orWhere('person_code', $code)->orWhere('username', $code)
                ->when(ctype_digit($code), fn ($w) => $w->orWhere('id', (int) $code)))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Called by the queue when the job finally fails, so the failure is recorded. */
    public function failed(Throwable $e): void
    {
        Log::error('[Digests] daily digest job failed: '.$e->getMessage());
    }
}
