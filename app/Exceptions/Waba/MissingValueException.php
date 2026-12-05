<?php

declare(strict_types=1);

namespace App\Exceptions\Waba;

use RuntimeException;

/** A template variable has no value for a recipient (empty column and no fallback): that recipient fails locally. */
final class MissingValueException extends RuntimeException {}
