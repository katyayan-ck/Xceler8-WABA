<?php

namespace App\Rules;

use App\Support\Formats\CodeFormat as Formats;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A code of one family of the code-format registry (`App\Support\Formats\CodeFormat`, DEC-217 B-14) — added to an
 * entity field by `Field::code(…)->family('branch')`.
 */
class CodeFormat implements ValidationRule
{
    /** The registry family the value must fit. */
    public function __construct(private readonly string $family) {}

    /** Fail unless the value fits the family's pattern. */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Formats::matches($this->family, $value)) {
            $fail('The :attribute must be '.Formats::describe($this->family).'.');
        }
    }
}
