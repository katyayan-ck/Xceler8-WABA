<?php

declare(strict_types=1);

namespace App\Imports\Waba;

use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;

/**
 * Reads a campaign contact file (xlsx / xls / csv) as plain rows through `Excel::toArray()`; WabaContactParser turns the
 * rows into recipients. Formulas are read as their values.
 */
final class WabaContactsImport implements WithCalculatedFormulas {}
