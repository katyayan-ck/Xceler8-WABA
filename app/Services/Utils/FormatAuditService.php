<?php

declare(strict_types=1);

namespace App\Services\Utils;

use App\Support\Formats\CodeFormat;
use Illuminate\Database\Eloquent\Model;

/**
 * Finds stored codes that break their family in the code-format registry (DEC-217 B-14, to-do 1.13 / F4) — read-only;
 * deleted rows included (codes stay unique with them). `php artisan formats:audit` prints it and fails when anything
 * is found.
 *
 *   app(FormatAuditService::class)->run();
 *   // ['branch' => ['rows' => 3, 'bad' => []], 'division' => ['rows' => 24, 'bad' => ['CR S']], …]
 */
final class FormatAuditService
{
    /**
     * @return array<string, array{rows: int, bad: list<string>}>
     */
    public function run(): array
    {
        $out = [];
        foreach (CodeFormat::stored() as $family => [$class, $column]) {
            /** @var Model $model */
            $model = new $class;
            $values = $model->newQueryWithoutScopes()->whereNotNull($column)->pluck($column)->map(fn ($v) => (string) $v);
            $out[$family] = [
                'rows' => $values->count(),
                'bad' => $values->reject(fn (string $v) => CodeFormat::matches($family, $v))->values()->all(),
            ];
        }

        return $out;
    }
}
