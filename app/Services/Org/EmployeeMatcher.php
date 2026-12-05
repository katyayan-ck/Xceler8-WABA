<?php

declare(strict_types=1);

namespace App\Services\Org;

use App\Models\Admin\Employee;

/**
 * The employee code of a person an import names (DEC-298, owner 20-11: "any name except the customer name which refers
 * to our user database will be mapped … saved as free text and then mapped into the code; if it is not mapped it will
 * remain blank"). Matched on the Mile Id first, then on the name — compared without case, spaces or punctuation, and only
 * when exactly one active employee has it (two people of one name are never guessed). Null = no match.
 *
 *   app(EmployeeMatcher::class)->code(mileId: 'MILE123', name: 'Ravi Kumar');   // 'BMPL-0042' or null
 */
class EmployeeMatcher
{
    /** @var array<string, list<string>>|null normalised name => employee codes */
    private ?array $byName = null;

    /** @var array<string, string> normalised Mile Id => employee code */
    private array $byMileId = [];

    /** The employee code for a Mile Id and / or a name, or null. */
    public function code(?string $mileId = null, ?string $name = null): ?string
    {
        $this->load();
        $mile = self::norm((string) $mileId);
        if ($mile !== '' && isset($this->byMileId[$mile])) {
            return $this->byMileId[$mile];
        }
        $codes = $this->byName[self::norm((string) $name)] ?? [];

        return count($codes) === 1 ? $codes[0] : null;
    }

    /** Forget the loaded employees (a new run). */
    public function reset(): void
    {
        $this->byName = null;
        $this->byMileId = [];
    }

    private function load(): void
    {
        if ($this->byName !== null) {
            return;
        }
        $this->byName = [];
        $employees = Employee::query()->where('employment_status', 'active')
            ->with('person:person_code,first_name,middle_name,last_name,display_name')
            ->get(['code', 'mile_id', 'person_code']);
        foreach ($employees as $employee) {
            $code = (string) $employee->getAttribute('code');
            $mile = self::norm((string) $employee->getAttribute('mile_id'));
            if ($mile !== '') {
                $this->byMileId[$mile] = $code;
            }
            $person = $employee->getRelation('person');
            if ($person === null) {
                continue;
            }
            $first = (string) $person->getAttribute('first_name');
            $last = (string) $person->getAttribute('last_name');
            $names = array_unique(array_filter([
                self::norm((string) $person->getAttribute('display_name')),
                self::norm($first.' '.$person->getAttribute('middle_name').' '.$last),
                self::norm($first.' '.$last),
            ]));
            foreach ($names as $name) {
                $this->byName[$name][] = $code;
            }
        }
        foreach ($this->byName as $name => $codes) {
            $this->byName[$name] = array_values(array_unique($codes));
        }
    }

    private static function norm(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower(trim($value)));
    }
}
