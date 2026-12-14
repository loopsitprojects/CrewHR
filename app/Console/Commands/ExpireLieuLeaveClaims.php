<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Modules\Leave\Services\ExternalLieuLeaveService;

class ExpireLieuLeaveClaims extends Command
{
    protected $signature = 'lieu:expire-claims';

    protected $description = 'Expire unused Lieu Leave claims older than 30 days and deduct them from balances';

    public function handle(ExternalLieuLeaveService $service): int
    {
        $count = $service->expireStaleClaims();
        $this->info("Expired {$count} stale Lieu Leave claim(s).");

        return self::SUCCESS;
    }
}
