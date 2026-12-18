<?php

namespace App\Jobs\Tickets;

use App\Actions\Tickets\ExpireReservationAction;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

class ReleaseExpiredReservations implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * How many reservations are loaded at a time.
     */
    private const CHUNK_SIZE = 100;

    /**
     * Release the reservations whose time ran out, so a number that was held and never paid does not stay
     * blocked forever, which was a bug of the legacy system. It only looks at reservations: the ones under
     * review or paid never expire. Each one is released by the action, which checks it again under a lock.
     *
     * @param \App\Actions\Tickets\ExpireReservationAction $expireReservation
     *
     * @return void
     */
    public function handle(ExpireReservationAction $expireReservation): void
    {
        Purchase::query()
            ->where('status', PurchaseStatus::Reserved)
            ->where('expires_at', '<=', Carbon::now())
            ->chunkById(self::CHUNK_SIZE, function ($purchases) use ($expireReservation): void {
                foreach ($purchases as $purchase) {
                    $expireReservation->handle($purchase);
                }
            });
    }
}
