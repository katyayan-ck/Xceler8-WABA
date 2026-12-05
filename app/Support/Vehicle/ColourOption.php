<?php

declare(strict_types=1);

namespace App\Support\Vehicle;

use ArrayAccess;
use JsonSerializable;

/**
 * One colour of a variant in a vehicle dropdown (DEC-165, `VehicleService::colorOptions()`): `code` (colour code),
 * `name`, `variant_code` (the full vehicle code a record stores). Read as `$c->code` or `$c['code']`; JSON gives the same
 * keys.
 *
 * @implements ArrayAccess<string, mixed>
 */
final class ColourOption implements ArrayAccess, JsonSerializable
{
    /** One colour and the full code it stands for. */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $variant_code,
    ) {}

    /** @return array<string, string> */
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
        throw new \LogicException('ColourOption is read-only.');
    }

    /** Read-only. */
    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('ColourOption is read-only.');
    }
}
