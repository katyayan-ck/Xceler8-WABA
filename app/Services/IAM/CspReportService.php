<?php

declare(strict_types=1);

namespace App\Services\IAM;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Content Security Policy violation reports (go-live S10, DEC-111). Browsers post them to `POST csp-report` while
 * `security.csp_mode` is report (or enforce); each distinct violation (directive × blocked host × page path) is logged
 * once an hour as `[CSP] violation`. Only the directive, the blocked origin and the page path are kept — never query
 * strings, IPs or user data.
 *   $reports->record($request->getContent());   // returns how many new violations were logged
 */
class CspReportService
{
    /** Bodies larger than this are ignored (a real report is well under 2 KB). */
    public const MAX_BYTES = 16384;

    /** Seconds before the same violation is logged again. */
    private const DEDUPE_SECONDS = 3600;

    /**
     * Log the violations in a report body: the legacy `report-uri` form (`{"csp-report": {...}}`) or the Reporting
     * API form (`[{"type": "csp-violation", "body": {...}}]`). Unknown or oversized bodies are ignored.
     */
    public function record(string $body): int
    {
        if ($body === '' || strlen($body) > self::MAX_BYTES) {
            return 0;
        }
        $data = json_decode($body, true);
        if (! is_array($data)) {
            return 0;
        }

        $logged = 0;
        foreach ($this->violations($data) as $v) {
            $key = 'csp-report.'.md5(implode('|', $v));
            if (Cache::add($key, true, self::DEDUPE_SECONDS)) {
                Log::warning('[CSP] violation', $v);
                $logged++;
            }
        }

        return $logged;
    }

    /**
     * @param  array<mixed>  $data
     * @return list<array{directive: string, blocked: string, page: string}>
     */
    private function violations(array $data): array
    {
        $raw = [];
        if (isset($data['csp-report']) && is_array($data['csp-report'])) {
            $r = $data['csp-report'];
            $raw[] = [$r['effective-directive'] ?? $r['violated-directive'] ?? '', $r['blocked-uri'] ?? '', $r['document-uri'] ?? ''];
        } elseif (array_is_list($data)) {
            foreach ($data as $item) {
                if (is_array($item) && ($item['type'] ?? '') === 'csp-violation' && is_array($item['body'] ?? null)) {
                    $b = $item['body'];
                    $raw[] = [$b['effectiveDirective'] ?? '', $b['blockedURL'] ?? '', $b['documentURL'] ?? ($item['url'] ?? '')];
                }
            }
        }

        $out = [];
        foreach ($raw as [$directive, $blocked, $page]) {
            $directive = mb_substr(trim((string) $directive), 0, 60);
            if ($directive === '') {
                continue;
            }
            $out[] = ['directive' => $directive, 'blocked' => $this->origin((string) $blocked), 'page' => $this->path((string) $page)];
        }

        return $out;
    }

    /** "https://cdn.example.com" from a blocked URL; keywords such as `inline` / `eval` stay as they are. */
    private function origin(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['host'])) {
            return mb_substr($url, 0, 40);
        }

        return ($parts['scheme'] ?? 'https').'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /** The page path without the query string or fragment. */
    private function path(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        return mb_substr(is_string($path) ? $path : '', 0, 200);
    }
}
