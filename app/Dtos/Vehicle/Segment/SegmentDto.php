<?php

namespace App\Dtos\Vehicle\Segment;

/** A segment's code and name as a plain value object. */
class SegmentDto
{
    /** A segment DTO from its code and name. */
    public function __construct(
        public string $code,
        public string $name
    ) {}

    /** A segment DTO from an array with `code` and `name`. */
    public static function fromArray(
        array $data
    ): self {
        return new self(
            code: strtoupper(trim($data['code'])),
            name: strtoupper(trim($data['name']))
        );
    }
}
