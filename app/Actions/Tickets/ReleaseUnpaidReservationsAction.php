<?php

namespace App\Actions\Tickets;

use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Collection;

class ReleaseUnpaidReservationsAction
{
    /**
     * Give back the numbers of the reservations of a raffle that nobody said were paid and mark them as released, which a raffle that
     * stops selling does, whether it closed with a result or was cancelled. It does not warn the buyers and the purchases that were
     * paid or are under review stay as they are. It has to run inside the transaction that locks the raffle. It returns the
     * purchases that were released, as they were before.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\Purchase>
     */
    public function handle(Raffle $raffle): Collection
    {
        $reserved = $raffle->purchases()->where('status', PurchaseStatus::Reserved)->get();

        Ticket::query()->whereIn('purchase_id', $reserved->modelKeys())->delete();

        Purchase::query()->whereIn('id', $reserved->modelKeys())->update([
            'status' => PurchaseStatus::Released,
            'expires_at' => null,
        ]);

        return $reserved;
    }
}
