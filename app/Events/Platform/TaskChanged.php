<?php

declare(strict_types=1);

namespace App\Events\Platform;

use Illuminate\Foundation\Events\Dispatchable;

/** Fired after every successful task write (FRS availability law 5). $change is the action or new status. */
final class TaskChanged
{
    use Dispatchable;

    /** A task changed (created, updated, followed up, deleted…) by an actor. */
    public function __construct(
        public readonly int $taskId,
        public readonly string $change,
        public readonly ?int $actorId,
    ) {}
}
