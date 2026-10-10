<?php

namespace App\Http\Controllers;

use App\Services\IAM\CspReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * `POST csp-report` (DEC-111): receives Content Security Policy violation reports from browsers. Public (browsers send
 * them without a session or CSRF token), throttled, answers 204 whatever the body.
 */
class CspReportController extends Controller
{
    /** Inject the service that logs the violations. */
    public function __construct(private readonly CspReportService $reports) {}

    /** Log the report's violations and answer 204 No Content. */
    public function __invoke(Request $request): Response
    {
        $this->reports->record((string) $request->getContent());

        return response()->noContent();
    }
}
