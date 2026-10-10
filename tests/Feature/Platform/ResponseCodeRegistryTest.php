<?php

namespace Tests\Feature\Platform;

use App\Models\IAM\Module;
use App\Models\IAM\Process;
use App\Support\Permissions\PermissionCode;
use App\Support\ResponseCodes\ResponseCodeRegistry;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Response-code registry (DEC-097, W19b): MMPPAAR codes build, parse and resolve to message / HTTP / status; the registry
 * covers every IAM module, process and permission activity, with unique numbers and wording for each.
 */
class ResponseCodeRegistryTest extends TestCase
{
    private function codes(): ResponseCodeRegistry
    {
        return app(ResponseCodeRegistry::class);
    }

    public function test_a_code_is_built_parsed_and_described(): void
    {
        $code = $this->codes()->code('SLS', 'BKNG', 'KYC', 'success');

        $this->assertSame(1203051, $code);
        $this->assertSame(['module' => 'SLS', 'process' => 'BKNG', 'activity' => 'KYC', 'result' => 'success'], $this->codes()->parse($code));
        $this->assertSame('KYC saved.', $this->codes()->message($code));
        $this->assertSame([200, 'Success'], [$this->codes()->httpStatus($code), $this->codes()->status($code)]);

        $missing = $this->codes()->code('SLS', 'QUOT', 'VIEW', 'not_found');
        $this->assertSame(1202014, $missing);
        $this->assertSame('The Quotation record was not found.', $this->codes()->message($missing));
        $this->assertSame([404, 'Failed'], [$this->codes()->httpStatus($missing), $this->codes()->status($missing)]);

        $timeout = $this->codes()->code('IAM', 'AUTH', 'OTP', 7);
        $this->assertSame([504, 'Timeout'], [$this->codes()->httpStatus($timeout), $this->codes()->status($timeout)]);
        $this->assertSame(401, $this->codes()->httpStatus($this->codes()->code('IAM', 'AUTH', 'LOGIN', 'unauthenticated')));
    }

    public function test_unknown_parts_are_programming_errors(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->codes()->code('SLS', 'NOPE', 'VIEW', 'success');
    }

    public function test_the_registry_covers_every_iam_module_process_and_activity_with_unique_numbers_and_wording(): void
    {
        $config = config('response_codes');
        $skip = [];   // the junk demo modules were removed (DA6, DEC-100)

        $modules = Module::query()->whereNotIn('code', $skip)->pluck('code')->all();
        $this->assertSame([], array_values(array_diff($modules, array_keys($config['modules']))), 'IAM modules without a number');

        $missingProcesses = Process::query()->whereNotIn('module_code', $skip)->get(['module_code', 'code'])
            ->reject(fn ($p) => isset($config['processes'][$p->module_code][$p->code]))->map(fn ($p) => $p->module_code.'.'.$p->code)->values()->all();
        $this->assertSame([], $missingProcesses, 'IAM processes without a number');

        $activities = Permission::query()->pluck('name')
            ->map(fn (string $n) => ($p = PermissionCode::parse($n)) && isset($config['modules'][$p['module']]) ? $p['activity'] : null)   // DEC-104
            ->filter()->unique()->values()->all();
        $this->assertSame([], array_values(array_diff($activities, array_keys($config['activities']))), 'permission activities without a number');

        $this->assertSame(count($config['modules']), count(array_unique($config['modules'])), 'module numbers are unique');
        $this->assertSame(count($config['activities']), count(array_unique($config['activities'])), 'activity numbers are unique');
        foreach ($config['processes'] as $module => $processes) {
            $this->assertSame(count($processes), count(array_unique($processes)), "{$module} process numbers are unique");
            foreach ($processes as $process => $n) {
                $this->assertNotSame("response_codes.processes.{$module}.{$process}", __("response_codes.processes.{$module}.{$process}"), "{$module}.{$process} has a name");
            }
        }
        foreach (array_keys($config['activities']) as $activity) {
            $this->assertNotSame("response_codes.activities.{$activity}", __("response_codes.activities.{$activity}"), "{$activity} has a name");
        }
        foreach ($config['results'] as $row) {
            $this->assertNotSame("response_codes.results.{$row['name']}", __("response_codes.results.{$row['name']}"));
        }
    }
}
