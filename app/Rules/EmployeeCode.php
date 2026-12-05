<?php

namespace App\Rules;

use App\Support\Formats\CodeFormat;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Employee code. No external standard governs this - it is purely an
 * internal, company-specific format. Kept identical to the shape the
 * only existing generator (UserCrudController::generateEmployeeCode())
 * produces, and confirmed to match all 200 real employee codes currently
 * in the database.
 */
class EmployeeCode implements ValidationRule
{
    /** Fail unless the value is an employee code (BMPL- and 4 digits). */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match(CodeFormat::pattern('employee'), $value)) {   // the registry, DEC-217 B-14
            $fail('The :attribute must be a valid employee code (e.g. BMPL-0001).');
        }
    }
}
