<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers on every response (go-live to-do S10). The Content Security Policy follows the setting
 * `security.csp_mode` (off | report | enforce, default enforce since DEC-216 / D-08; `report` only logs, for a trial of
 * a policy change). The policy still allows inline scripts / styles and the two CDNs. HSTS only over HTTPS.
 * Violations are posted to `POST csp-report` and logged (`CspReportService`, DEC-111).
 */
class SecurityHeaders
{
    /** Allowed external sources: the pinned CDNs and Google Fonts (see the project UI rules). */
    private const CSP = "default-src 'self'; "
        ."script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; "
        ."style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; "
        ."font-src 'self' data: https://fonts.gstatic.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; "
        ."img-src 'self' data: blob: https:; connect-src 'self'; frame-src 'self' blob:; object-src 'none'; "
        ."base-uri 'self'; form-action 'self'; frame-ancestors 'self'";

    /** Handle the request: baseline security headers on every response (go-live to-do S10). */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(self), microphone=(self), geolocation=(self), payment=()');
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        $mode = (string) rescue(fn () => setting('security.csp_mode', 'enforce'), 'enforce', false);   // DEC-216 / D-08
        if ($mode === 'enforce' || $mode === 'report') {
            // DEC-111: violations are reported to `POST csp-report` (legacy report-uri + Reporting API report-to)
            $report = rescue(fn () => route('csp.report'), null, false);
            $policy = self::CSP.($report ? "; report-uri {$report}; report-to csp" : '');
            if ($report) {
                $headers->set('Reporting-Endpoints', 'csp="'.$report.'"');
            }
            $headers->set($mode === 'enforce' ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only', $policy);
        }

        return $response;
    }
}
