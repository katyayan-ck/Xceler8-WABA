<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Utils;

use App\Http\Controllers\Controller;
use App\Services\Platform\Postal\PostalService;
use Illuminate\Http\JsonResponse;

/**
 * PIN look-up for the address fields of the sales screens (DEC-198): the screens call this instead of the India Post site,
 * so every look-up goes through PostalService (one source, cached). Answers in the India Post shape the screens' scripts
 * already read.
 */
class PostalController extends Controller
{
    /** Inject the postal service. */
    public function __construct(private readonly PostalService $postal) {}

    /** Admin action — GET /admin/utils/postal/{pincode} (route `utils.postal.lookup`); anyone who can view enquiries, quotations or bookings. */
    public function lookup(string $pincode): JsonResponse
    {
        if (! backpack_user()->canAny(['sls.enqr.vw', 'sls.quot.vw', 'sls.bkng.vw'])) {
            abort(403, 'Unauthorized. You do not have permission to look up PIN codes.');
        }

        return response()->json($this->postal->indiaPostShape($pincode));
    }
}
