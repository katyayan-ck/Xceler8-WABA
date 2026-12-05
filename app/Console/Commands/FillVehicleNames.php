<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Vehicle\VehicleService;
use App\Support\Audit\QueuedAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * DEC-242 (owner 06-11): fill the blank Custom Variant (= OEM variant name), Display Name (= OEM variant name, made
 * unique with the colour code), Colour Name (= colour code) and CODE:Name colour pairs of every vehicle (any status), and
 * make the Display Names several vehicles share unique. Default: the plan only;
 * `--apply` writes through VariantService. Every run saves its rows to storage/app/vehicle-names/.
 */
class FillVehicleNames extends Command
{
    protected $signature = 'vehicles:fill-names
        {--apply : Write the planned names}
        {--actor=1 : User id the changes are audited under}';

    protected $description = 'Fill missing Custom Variant, Display Name, Colour Name and colour pairs of every vehicle; make shared display names unique (DEC-242)';

    /** Plan (default) or fill (--apply). */
    public function handle(VehicleService $vehicles): int
    {
        $apply = (bool) $this->option('apply');
        $result = QueuedAudit::run((int) $this->option('actor'), fn () => $vehicles->fillDefaultNames($apply));
        $file = 'vehicle-names/'.($apply ? 'applied' : 'plan').'-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($file, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');

        $this->table(['Vehicles', 'Custom Variant', 'Display Name', 'Colour Name', 'Colours (CODE:Name)', 'Shared names made unique'],
            [[$result['vehicles'], $result['custom_variant'], $result['display_name'], $result['colour_name'], $result['colours'], $result['renamed']]]);
        $this->table(['Code', 'Custom Variant', 'Display Name', 'Colour Name'], array_map(fn (array $r) => array_values($r), array_slice($result['rows'], 0, 15)));
        $this->info(($apply ? 'Filled' : 'Plan (nothing written)').' — every row in storage/app/'.$file);

        return self::SUCCESS;
    }
}
