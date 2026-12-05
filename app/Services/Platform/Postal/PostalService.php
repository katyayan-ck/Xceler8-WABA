<?php

declare(strict_types=1);

namespace App\Services\Platform\Postal;

use App\Support\Result;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * PIN look-ups — the one source of truth (DEC-198, owner 19-10): the India Post API (`config('services.postal.url')`),
 * cached per PIN (`services.postal.cache_days`; a PIN India Post does not know is cached for an hour, an outage not at
 * all). Screens call the signed-in endpoint `utils.postal.lookup`; services call this class. No pincode table.
 *
 *   $r = app(PostalService::class)->lookup('334001');
 *   $r->ok ? $r->data['states'] : $r->code;   // INVALID | NOT_FOUND | UNAVAILABLE
 *   // data: pincode, post_offices [{name, branch_type, delivery, block, district, division, region, circle, state,
 *   //       country}], vpos, tehsils (block, else district), districts, states
 *   app(PostalService::class)->indiaPostShape('334001');   // [{Status, Message, PostOffice}] for the screens' scripts
 */
final class PostalService
{
    /** A PIN is six digits, the first not 0. */
    public static function isPincode(string $pincode): bool
    {
        return (bool) preg_match('/^[1-9]\d{5}$/', $pincode);
    }

    /** The post offices and the places they belong to for a PIN. */
    public function lookup(?string $pincode): Result
    {
        $pin = preg_replace('/\D/', '', (string) $pincode) ?? '';
        if (! self::isPincode($pin)) {
            return Result::fail('INVALID', 'A PIN code is 6 digits.');
        }
        $offices = $this->offices($pin);
        if ($offices === null) {
            return Result::fail('UNAVAILABLE', 'The PIN look-up service is not answering — enter the address by hand.');
        }
        if ($offices === []) {
            return Result::fail('NOT_FOUND', "PIN {$pin} is not known to India Post.");
        }
        $pluck = fn (callable $value) => array_values(array_unique(array_filter(array_map($value, $offices))));

        return Result::ok([
            'pincode' => $pin,
            'post_offices' => $offices,
            'vpos' => $pluck(fn (array $o) => $o['name']),
            'tehsils' => $pluck(fn (array $o) => $o['block'] !== '' && strtoupper($o['block']) !== 'NA' ? $o['block'] : $o['district']),
            'districts' => $pluck(fn (array $o) => $o['district']),
            'states' => $pluck(fn (array $o) => $o['state']),
        ]);
    }

    /**
     * The India Post answer shape (`[{Status, Message, PostOffice: [{Name, Block, District, State, …}]}]`) — what the
     * address scripts of the enquiry / booking screens read; built from the cached look-up.
     *
     * @return list<array<string, mixed>>
     */
    public function indiaPostShape(?string $pincode): array
    {
        $result = $this->lookup($pincode);
        if (! $result->ok) {
            return [['Status' => 'Error', 'Message' => $result->message, 'PostOffice' => null]];
        }

        return [['Status' => 'Success', 'Message' => 'Number of Post office(s) found: '.count($result->data['post_offices']),
            'PostOffice' => array_map(fn (array $o) => [
                'Name' => $o['name'], 'BranchType' => $o['branch_type'], 'DeliveryStatus' => $o['delivery'], 'Block' => $o['block'],
                'District' => $o['district'], 'Division' => $o['division'], 'Region' => $o['region'], 'Circle' => $o['circle'],
                'State' => $o['state'], 'Country' => $o['country'], 'Pincode' => $result->data['pincode'],
            ], $result->data['post_offices'])]];
    }

    /**
     * The PIN's post offices from the cache or the API; [] when India Post does not know the PIN, null when the API failed.
     *
     * @return list<array{name: string, branch_type: string, delivery: string, block: string, district: string, division: string, region: string, circle: string, state: string, country: string}>|null
     */
    private function offices(string $pin): ?array
    {
        $key = 'postal.pin.'.$pin;
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }
        try {
            // BUG-343: India Post resets connections that carry Guzzle's default user agent — send a neutral client name
            $response = Http::timeout(max(1, (int) config('services.postal.timeout', 8)))->acceptJson()
                ->withUserAgent((string) config('services.postal.user_agent', 'Mozilla/5.0 (compatible; PostalLookup/1.0)'))
                ->get(rtrim((string) config('services.postal.url'), '/').'/'.$pin);
            $body = $response->successful() ? $response->json() : null;
        } catch (Throwable $e) {
            Log::warning('Postal look-up failed', ['pincode' => $pin, 'error' => mb_substr($e->getMessage(), 0, 200)]);

            return null;
        }
        if (! is_array($body) || ! isset($body[0]) || ! is_array($body[0])) {
            Log::warning('Postal look-up: unexpected answer', ['pincode' => $pin, 'status' => $response->status()]);

            return null;
        }
        $text = fn (mixed $v) => trim((string) $v);
        $offices = array_values(array_map(fn (array $o) => [
            'name' => $text($o['Name'] ?? ''), 'branch_type' => $text($o['BranchType'] ?? ''), 'delivery' => $text($o['DeliveryStatus'] ?? ''),
            'block' => $text($o['Block'] ?? ''), 'district' => $text($o['District'] ?? ''), 'division' => $text($o['Division'] ?? ''),
            'region' => $text($o['Region'] ?? ''), 'circle' => $text($o['Circle'] ?? ''), 'state' => $text($o['State'] ?? ''),
            'country' => $text($o['Country'] ?? ''),
        ], array_filter((array) ($body[0]['PostOffice'] ?? []), 'is_array')));
        Cache::put($key, $offices, $offices === [] ? now()->addHour() : now()->addDays(max(1, (int) config('services.postal.cache_days', 30))));

        return $offices;
    }
}
