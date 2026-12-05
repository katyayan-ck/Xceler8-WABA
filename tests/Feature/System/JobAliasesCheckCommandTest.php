<?php

declare(strict_types=1);

namespace Tests\Feature\System;

use App\Models\Core\QueuedJob;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * To-do 1.15: `jobs:check-aliases` passes when no queued / failed job uses an old DEC-113 class name and fails (listing
 * it) when one does; a payload of the renamed `…Job` class does not count.
 */
class JobAliasesCheckCommandTest extends TestCase
{
    use DatabaseTransactions;

    public function test_it_fails_only_for_a_payload_with_an_old_class_name(): void
    {
        QueuedJob::query()->delete();
        $this->queue('App\\Jobs\\Platform\\SendOutboxMessageJob');   // the renamed class: fine
        $this->artisan('jobs:check-aliases')->assertSuccessful();

        $this->queue('App\\Jobs\\Platform\\SendOutboxMessage');      // the old alias: blocks the deletion
        $this->artisan('jobs:check-aliases')->assertFailed();
    }

    /** A database-queue row whose serialised payload names the class the way Laravel writes it. */
    private function queue(string $class): void
    {
        $payload = json_encode(['displayName' => $class, 'data' => ['commandName' => $class, 'command' => 'O:'.strlen($class).':"'.$class.'":0:{}']]);
        (new QueuedJob)->forceFill(['queue' => 'default', 'payload' => $payload, 'attempts' => 0, 'available_at' => time(), 'created_at' => time()])->save();
    }
}
