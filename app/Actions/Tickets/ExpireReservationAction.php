<?php

namespace App\Actions\Tickets;

use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ExpireReservationAction
{
    /**
     * Release a reservation whose time ran out: its numbers go back to being free, by deleting them, and
     * its quantity stops counting, by changing the status. The purchase is read again under a lock, after
     * the raffle row and in the same order as the other actions, and only a reservation that is still
     * reserved and already expired is released. A buyer that reported the payment in the meantime keeps
     * the numbers, and so does a purchase under review or paid, which never expire.
     *
     * @param \App\Models\Purchase $purchase
     *
     * @return bool
     */
    public function handle(Purchase $purchase): bool
    {
        return DB::transaction(function () use ($purchase): bool {
            Raffle::query()->whereKey($purchase->raffle_id)->lockForUpdate()->firstOrFail();
            $purchase = $purchase->reloadLocked();

            if ($purchase->status !== PurchaseStatus::Reserved || ! $this->hasExpired($purchase)) {
                return false;
            }

            $purchase->tickets()->delete();
            $purchase->forceFill(['status' => PurchaseStatus::Expired])->save();

            return true;
        });
    }

    /**
     * Determine whether the time of the reservation is over. The moment it expires already counts.
     *
     * @param \App\Models\Purchase $purchase
     *
     * @return bool
     */
    private function hasExpired(Purchase $purchase): bool
    {
        return $purchase->expires_at !== null && $purchase->expires_at->lte(Carbon::now());
    }
}
