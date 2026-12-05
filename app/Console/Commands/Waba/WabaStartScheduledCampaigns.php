<?php

declare(strict_types=1);

namespace App\Console\Commands\Waba;

use App\Services\Waba\WabaCampaignService;
use Illuminate\Console\Command;

/** Starts the scheduled WhatsApp campaigns whose time has come (run every minute by the scheduler, routes/console.php). */
class WabaStartScheduledCampaigns extends Command
{
    protected $signature = 'waba:start-scheduled';

    protected $description = 'Start the scheduled WABA campaigns that are due';

    /** Start every scheduled campaign that is due; prints how many started. */
    public function handle(WabaCampaignService $campaigns): int
    {
        $started = $campaigns->startDue();
        $this->info("Started {$started} scheduled campaign(s).");

        return self::SUCCESS;
    }
}
