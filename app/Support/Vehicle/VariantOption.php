<?php

declare(strict_types=1);

namespace App\Support\Vehicle;

use ArrayAccess;
use JsonSerializable;

/**
 * One commercial variant in a vehicle dropdown (DEC-165, `VehicleService::variantOptions()`). Read as `$v->code` or
 * `$v['code']`; JSON gives the same keys.
 *
 * @implements ArrayAccess<string, mixed>
 */
final class VariantOption implements ArrayAccess, JsonSerializable
{
    /** One variant: its group key, name and the attributes the forms show. */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly mixed $seating_capacity,
        public readonly int $colours,
        public readonly mixed $fuel_type_id,
        public readonly mixed $transmission,
        public readonly mixed $drivetrain,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return get_object_vars($this);
    }

    /** Whether the key is one of the option's fields. */
    public function offsetExists(mixed $offset): bool
    {
        return property_exists($this, (string) $offset);
    }

    /** The field's value (array access, like the Eloquent rows this replaced). */
    public function offsetGet(mixed $offset): mixed
    {
        return $this->offsetExists($offset) ? $this->{(string) $offset} : null;
    }

    /** Read-only. */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('VariantOption is read-only.');
    }

    /** Read-only. */
    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('VariantOption is read-only.');
    }
}
