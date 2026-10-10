<?php

declare(strict_types=1);

namespace App\Events\Platform;

use Illuminate\Foundation\Events\Dispatchable;

/** Domain event: an entry (event or remark) was added to a record's timeline. */
final class ChatEntryAdded
{
    use Dispatchable;

    /** A timeline entry was added (master, thread, kind). */
    public function __construct(
        public readonly int $masterId,
        public readonly int $threadId,
        public readonly string $kind,
        public readonly string $action,
    ) {}
}
