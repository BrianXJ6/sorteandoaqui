<?php

namespace App\Actions\Raffles;

use App\Actions\Tickets\ReleaseUnpaidReservationsAction;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Raffles\RaffleNotCancellable;
use App\Models\Raffle;
use App\Notifications\Raffles\RaffleCancelled;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class CancelRaffleAction
{
    /**
     * Create the action.
     *
     * @param \App\Actions\Tickets\ReleaseUnpaidReservationsAction $releaseUnpaidReservations
     *
     * @return void
     */
    public function __construct(private readonly ReleaseUnpaidReservationsAction $releaseUnpaidReservations)
    {
    }

    /**
     * Cancel a raffle that is on sale, which is how an organizer gives up on it half way. Sales stop for good, the reservations that were
     * not paid are released, and the purchases that were paid or are under review stay as they are, since giving the money back is between
     * the organizer and the buyer, who is told about the cancellation by e-mail, in the queue, together with the buyers whose reservation
     * was released, since one of them may have paid without saying so. Cancelling a raffle that was already cancelled changes
     * nothing and warns nobody again. The raffle row is locked so a cancellation and a new reservation, or a result, cannot cross.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return \App\Models\Raffle
     *
     * @throws \App\Exceptions\Raffles\RaffleNotCancellable
     */
    public function handle(Raffle $raffle): Raffle
    {
        return DB::transaction(function () use ($raffle): Raffle {
            $raffle = $raffle->reloadLocked();

            if ($raffle->isCancelled()) {
                return $raffle;
            }

            if ($raffle->status !== RaffleStatus::Active) {
                throw new RaffleNotCancellable();
            }

            $toWarn = $raffle->purchases()
                ->whereIn('status', [PurchaseStatus::Reserved, PurchaseStatus::UnderReview, PurchaseStatus::Paid])
                ->get();

            $this->releaseUnpaidReservations->handle($raffle);

            $raffle->forceFill(['status' => RaffleStatus::Cancelled, 'cancelled_at' => Carbon::now()])->save();

            foreach ($toWarn as $purchase) {
                Notification::route('mail', [$purchase->buyer_email => $purchase->buyer_name])
                    ->notify(new RaffleCancelled($purchase));
            }

            return $raffle;
        });
    }
}
