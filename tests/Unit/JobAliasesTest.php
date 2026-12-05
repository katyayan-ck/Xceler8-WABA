<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * DEC-113 (to-do 1.10): the platform jobs gained the `Job` suffix. A job queued before the deploy is stored under its
 * old class name, so each old name must still unserialise into a job that runs the renamed class's code.
 */
class JobAliasesTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function renamedJobs(): array
    {
        $names = [
            'AutoCloseResolvedTickets', 'FlagMissingCallRecordings', 'FlagTicketSlaBreaches', 'PurgeDeletedDocuments',
            'PurgeHelpUsage', 'PurgeSupportBundles', 'SendOutboxMessage', 'SendPushNotification',
        ];

        return array_combine($names, array_map(fn (string $old) => [$old], $names));
    }

    #[DataProvider('renamedJobs')]
    public function test_a_payload_queued_under_the_old_name_unserialises_into_the_renamed_job(string $old): void
    {
        $oldClass = 'App\Jobs\Platform\\'.$old;
        $newClass = $oldClass.'Job';
        $job = (new ReflectionClass($newClass))->newInstanceWithoutConstructor();

        $payload = serialize($job);
        $legacy = str_replace('O:'.strlen($newClass).':"'.$newClass.'"', 'O:'.strlen($oldClass).':"'.$oldClass.'"', $payload);
        $this->assertNotSame($payload, $legacy);

        $restored = unserialize($legacy);
        $this->assertInstanceOf($newClass, $restored);
        $this->assertSame($oldClass, $restored::class);
    }
}
