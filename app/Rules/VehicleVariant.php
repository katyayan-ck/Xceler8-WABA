<?php

namespace App\Rules;

use App\Services\Vehicle\VehicleService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A vehicle variant (DEC-165): either a variant code (the OEM code without its 2-character colour, what the variant
 * dropdowns send) or a full vehicle code of one of its colours. Replaces `exists:xlr8_vehicle_variant,code`, which only
 * accepts full codes.
 */
class VehicleVariant implements ValidationRule
{
    /** Fail unless the value names a variant that has at least one vehicle row. */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || app(VehicleService::class)->variantRows($value, false)->isEmpty()) {
            $fail('The selected :attribute is not a known vehicle variant.');
        }
    }
}
