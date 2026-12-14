<?php

namespace App\Console\Commands;

use App\Models\DeviceChallenge;
use App\Models\StorageReservation;
use App\Services\LicenseService;
use App\Services\LicenseTransferService;
use Illuminate\Console\Command;

class ExpireOverdueTransfersCommand extends Command
{
    protected $signature = 'licenses:security-maintenance';

    protected $description = 'Expire overdue licenses, subscriptions, transfer tokens, reclaim expired storage reservations, and prune old consumed device challenges';

    public function handle(LicenseTransferService $transferService, LicenseService $licenseService): int
    {
        $expiredLicenses = $licenseService->syncExpiredLicenses();
        $expiredTransfers = $transferService->expireOverdueTransfers();

        $expiredReservations = StorageReservation::where('status', StorageReservation::STATUS_RESERVED)
            ->where('expires_at', '<=', now())
            ->update(['status' => StorageReservation::STATUS_EXPIRED]);

        $prunedChallenges = DeviceChallenge::where('expires_at', '<', now()->subHours(24))->delete();

        $this->info("Maintenance complete: expired_licenses={$expiredLicenses}, expired_transfers={$expiredTransfers}, expired_storage_reservations={$expiredReservations}, pruned_challenges={$prunedChallenges}");

        return self::SUCCESS;
    }
}
