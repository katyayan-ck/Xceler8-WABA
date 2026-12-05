<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Illuminate\Support\Facades\Auth;

/**
 * Audit rows for work that runs on the queue (DEC-216, finding D-11): auditing skips console runs by config
 * (`audit.console` = false — seeders and maintenance commands stay quiet), so queued imports used to leave no per-record
 * audit trail. `run()` switches auditing on for the closure only, with the given user as the actor when nobody is
 * signed in (a queue worker), then restores both.
 *
 *   QueuedAudit::run($import->created_by, fn () => $definition->import($path, $wef));
 */
final class QueuedAudit
{
    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function run(?int $actorId, callable $work): mixed
    {
        $before = config('audit.console');
        config(['audit.console' => true]);
        $guard = Auth::guard(backpack_guard_name());
        $actorSet = false;
        if ($actorId && ! $guard->check()) {
            $actorSet = (bool) $guard->onceUsingId($actorId);   // the audit rows name the uploader, not "system"
        }
        try {
            return $work();
        } finally {
            config(['audit.console' => $before]);
            if ($actorSet && method_exists($guard, 'forgetUser')) {
                $guard->forgetUser();
            }
        }
    }
}
