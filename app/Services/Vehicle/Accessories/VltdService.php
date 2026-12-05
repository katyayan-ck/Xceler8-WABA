<?php

declare(strict_types=1);

namespace App\Services\Vehicle\Accessories;

use App\Models\Vehicle\Accessory;

/**
 * The GPS VLTD device a taxi must carry (DEC-285 / DEC-288, owner 21-11 / 22-11): its amount for one vehicle — the MRP of
 * the active GPS VLTD accessory whose scope fits the vehicle for the Passenger permit (or a blank permit), the most
 * specific scope winning (variant, then model, then segment; blank = any). One rule for the Taxi price list (in its
 * Price) and the quotation (filled for the taxi permit). Read-only; the rates are read once per instance.
 *
 *   app(VltdService::class)->amountFor('PV', 'SCORPIO-N', ['AZ1096YDT6A4DA01BZ']);   // 14999.0
 */
class VltdService
{
    /** @var list<array{amount: float, segment: string, model: string, variant: string, rank: int}>|null */
    private ?array $rates = null;

    /**
     * The VLTD amount of one vehicle (0 when no GPS VLTD accessory fits it).
     *
     * @param  list<string>  $codes  the vehicle's variant / OEM codes (a variant-scoped row matches any of them)
     */
    public function amountFor(?string $segment, ?string $model, array $codes = []): float
    {
        $segment = strtoupper(trim((string) $segment));
        $model = strtoupper(trim((string) $model));
        $codes = array_values(array_filter(array_map(fn ($c) => strtoupper(trim((string) $c)), $codes)));
        $best = null;
        foreach ($this->rates() as $rate) {
            if (($rate['segment'] !== '' && $rate['segment'] !== $segment)
                || ($rate['model'] !== '' && $rate['model'] !== $model)
                || ($rate['variant'] !== '' && ! in_array($rate['variant'], $codes, true))) {
                continue;
            }
            if ($best === null || $rate['rank'] > $best['rank']) {
                $best = $rate;
            }
        }

        return $best['amount'] ?? 0.0;
    }

    /**
     * The active GPS VLTD accessories with their scopes that fit a taxi (permit Passenger, Any or blank).
     *
     * @return list<array{amount: float, segment: string, model: string, variant: string, rank: int}>
     */
    private function rates(): array
    {
        if ($this->rates !== null) {
            return $this->rates;
        }
        $out = [];
        Accessory::query()->where('type', Accessory::TYPE_GPS_VLTD)->where('status', 1)
            ->with(['scopes' => fn ($q) => $q->where('status', 1)])->get(['part_no', 'mrp'])
            ->each(function (Accessory $a) use (&$out): void {
                foreach ($a->scopes as $scope) {
                    $permit = strtoupper(trim((string) $scope->permit));
                    if ($permit !== '' && $permit !== 'PASSENGER' && $permit !== 'ANY') {
                        continue;
                    }
                    $segment = strtoupper(trim((string) $scope->segment_code));
                    $model = strtoupper(trim((string) $scope->model_code));
                    $variant = strtoupper(trim((string) $scope->variant_code));
                    $out[] = ['amount' => (float) $a->mrp, 'segment' => $segment, 'model' => $model, 'variant' => $variant,
                        'rank' => ($variant !== '' ? 4 : 0) + ($model !== '' ? 2 : 0) + ($segment !== '' ? 1 : 0)];
                }
            });

        return $this->rates = $out;
    }
}
