<?php

namespace Tests\Unit\Architecture;

use App\Support\Formats\CodeFormat;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * DEC-217 B-14 (to-do 1.12 / F7 guard rails): the codes written in the code follow the code-format registry —
 * permission names in checks, route names, setting keys, result codes and platform entity types.
 */
class CodeLiteralFormatTest extends TestCase
{
    /** Route-name prefixes of vendor packages (their names are not ours). */
    private const VENDOR_ROUTES = ['l5-swagger.', 'laradocs.', 'sanctum.', 'ignition.', 'debugbar.', 'livewire.', 'basset.', 'storage.'];

    /** @return array<string, string> "file:line" => literal, for every match of $pattern in app/, routes/ and the views */
    private function literals(string $pattern): array
    {
        $out = [];
        $finder = (new Finder)->files()->name('*.php')->in([base_path('app'), base_path('routes'), resource_path('views')]);
        foreach ($finder as $file) {
            foreach (preg_split('/\R/', $file->getContents()) ?: [] as $i => $line) {
                if (preg_match_all($pattern, $line, $m)) {
                    foreach ($m[1] as $literal) {
                        $out[$file->getRelativePathname().':'.($i + 1)] = $literal;
                    }
                }
            }
        }

        return $out;
    }

    public function test_permission_names_in_checks_follow_the_permission_format(): void
    {
        // a literal followed by `.` is the start of a name built at runtime ('org.brch.'.$act) — not checked here
        $literals = $this->literals("/(?:->can|@can|hasPermissionTo|givePermissionTo|'can:)\(?'([a-z][a-z0-9_.]+)'(?!\s*\.)/");

        $this->assertNotEmpty($literals);
        $bad = array_filter($literals, fn (string $code) => ! CodeFormat::matches('permission', $code));
        $this->assertSame([], $bad, 'permission literals outside module.process.activity');
    }

    public function test_route_names_follow_the_route_format(): void
    {
        $bad = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if ($name === '' || $name === 'backpack' || str_starts_with($name, 'generated::') || array_filter(self::VENDOR_ROUTES, fn (string $p) => str_starts_with($name, $p))) {
                continue;
            }
            if (! CodeFormat::matches('route_name', $name)) {
                $bad[] = $name;
            }
        }

        $this->assertSame([], $bad);
    }

    public function test_setting_keys_result_codes_and_entity_types_follow_their_formats(): void
    {
        $bad = [];
        foreach (array_keys((array) config('platform.settings')) as $key) {
            CodeFormat::matches('setting_key', (string) $key) || $bad[] = "setting {$key}";
        }
        foreach (array_keys((array) config('platform.entities')) as $type) {
            CodeFormat::matches('entity_type', (string) $type) && strlen((string) $type) <= 20 || $bad[] = "entity {$type}";
        }
        foreach ($this->literals("/Result::fail\('([^']+)'(?!\s*\.)/") as $where => $code) {
            CodeFormat::matches('result_code', $code) || $bad[] = "result {$code} ({$where})";
        }

        $this->assertSame([], $bad);
    }
}
