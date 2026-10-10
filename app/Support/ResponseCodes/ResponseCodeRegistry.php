<?php

namespace App\Support\ResponseCodes;

use InvalidArgumentException;

/**
 * The project response / error code registry (DEC-097, to-do W19b): `project_response_code` = **MMPPAAR** — module (2
 * digits) + process (2) + activity (2) + result (1). Numbers live in `config/response_codes.php`; messages in
 * `resources/lang/en/response_codes.php` (per module / process / activity / result, else the result's generic wording).
 *
 * Example:
 *
 *   $codes = app(ResponseCodeRegistry::class);
 *   $codes->code('SLS', 'BKNG', 'KYC', 'success');          // 1203051
 *   $codes->message(1203051);                                // "KYC saved."
 *   $codes->httpStatus(1203051); $codes->status(1203051);    // 200, "Success"
 *   $codes->parse(1203053);                                  // ['module' => 'SLS', 'process' => 'BKNG', 'activity' => 'KYC', 'result' => 'validation']
 *
 * An unknown module / process / activity / result is a programming error and throws InvalidArgumentException.
 */
class ResponseCodeRegistry
{
    /**
     * The code for a module / process / activity / result (result as its digit or its name).
     */
    public function code(string $module, string $process, string $activity, int|string $result): int
    {
        $m = $this->config('modules')[$module] ?? throw new InvalidArgumentException("Unknown response-code module {$module}.");
        $p = $this->config('processes')[$module][$process] ?? throw new InvalidArgumentException("Unknown response-code process {$module}.{$process}.");
        $a = $this->config('activities')[$activity] ?? throw new InvalidArgumentException("Unknown response-code activity {$activity}.");

        return (int) sprintf('%02d%02d%02d%d', $m, $p, $a, $this->resultDigit($result));
    }

    /**
     * Splits a code back into its codes.
     *
     * @return array{module: string, process: string, activity: string, result: string}
     */
    public function parse(int $code): array
    {
        $digits = str_pad((string) $code, 7, '0', STR_PAD_LEFT);
        if (strlen($digits) !== 7) {
            throw new InvalidArgumentException("Not a response code: {$code}.");
        }
        $module = array_search((int) substr($digits, 0, 2), $this->config('modules'), true);
        $process = $module === false ? false : array_search((int) substr($digits, 2, 2), $this->config('processes')[$module] ?? [], true);
        $activity = array_search((int) substr($digits, 4, 2), $this->config('activities'), true);
        $result = $this->config('results')[(int) substr($digits, 6, 1)]['name'] ?? null;
        if ($module === false || $process === false || $activity === false || $result === null) {
            throw new InvalidArgumentException("Unknown response code {$code}.");
        }

        return ['module' => (string) $module, 'process' => (string) $process, 'activity' => (string) $activity, 'result' => $result];
    }

    /**
     * The message for a code: `response_codes.messages.{MOD}.{PROC}.{ACT}.{result}` when written, else the result's
     * generic wording with the activity / process names filled in.
     *
     * @param  array<string, string|int>  $replace
     */
    public function message(int $code, array $replace = []): string
    {
        $c = $this->parse($code);
        $key = "response_codes.messages.{$c['module']}.{$c['process']}.{$c['activity']}.{$c['result']}";
        $replace += [
            'activity' => __("response_codes.activities.{$c['activity']}"),
            'process' => __("response_codes.processes.{$c['module']}.{$c['process']}"),
        ];
        $specific = __($key, $replace);

        return $specific !== $key ? $specific : __("response_codes.results.{$c['result']}", $replace);
    }

    /** The HTTP status that goes with a project response code's result. */
    public function httpStatus(int $code): int
    {
        return (int) $this->resultRow($code)['http'];
    }

    /** Success / Failed / Timeout (DEC-097). */
    public function status(int $code): string
    {
        return (string) $this->resultRow($code)['status'];
    }

    /** The result digit for a digit or a result name (`success`, `validation`, …). */
    public function resultDigit(int|string $result): int
    {
        $results = $this->config('results');
        if (is_int($result) && isset($results[$result])) {
            return $result;
        }
        foreach ($results as $digit => $row) {
            if ($row['name'] === $result) {
                return (int) $digit;
            }
        }
        throw new InvalidArgumentException("Unknown response-code result {$result}.");
    }

    /** @return array{name: string, http: int, status: string} */
    private function resultRow(int $code): array
    {
        return $this->config('results')[$code % 10];
    }

    /** @return array<mixed> */
    private function config(string $part): array
    {
        return (array) config("response_codes.{$part}", []);
    }
}
