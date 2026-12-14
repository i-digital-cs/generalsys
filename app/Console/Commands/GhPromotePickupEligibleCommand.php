<?php

namespace App\Console\Commands;

use App\Services\GeneralHouse\Orders\GhOrderStateService;
use Illuminate\Console\Command;

class GhPromotePickupEligibleCommand extends Command
{
    protected $signature = 'gh:promote-pickup-eligible';

    protected $description = 'Promote GH LATER→ACTION (08:00 Asia/Dubai pickup date, catch-up) and WORKING→DELIVERY (timing rules; invoice not required)';

    public function handle(GhOrderStateService $states): int
    {
        $action = $states->promoteEligibleLaterOrders();
        $delivery = $states->promoteEligibleWorkingToDelivery();
        $this->info("Promoted {$action} order(s) to ACTION; {$delivery} order(s) to DELIVERY.");

        return self::SUCCESS;
    }
}
