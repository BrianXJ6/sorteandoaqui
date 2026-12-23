<?php

namespace App\Actions\Raffles;

use App\Enums\Raffles\RaffleStatus;
use App\Exceptions\Raffles\RaffleNotCancellable;
use App\Models\Raffle;
use Illuminate\Support\Carbon;

class CancelRafflesPastTheTimeCapAction
{
    /**
     * Create the action.
     *
     * @param \App\Actions\Raffles\CancelRaffleAction $cancelRaffle
     *
     * @return void
     */
    public function __construct(private readonly CancelRaffleAction $cancelRaffle)
    {
    }

    /**
     * Cancel the raffles that are still on sale at the moment that they reach the time limit, six months after they were published, with the same cancellation
     * that the organizer has, so the buyers are warned. A raffle that got its result, or was cancelled, in the meantime is not touched, and one
     * that cannot be cancelled by a race does not stop the others. It returns how many raffles were cancelled.
     *
     * @return int
     */
    public function handle(): int
    {
        $cancelled = 0;

        Raffle::query()
            ->where('status', RaffleStatus::Active)
            ->where('published_at', '<=', Carbon::now()->subMonthsNoOverflow(Raffle::TIME_CAP_MONTHS)->addDays(3))
            ->get()
            ->filter(fn (Raffle $raffle): bool => $raffle->timeCapAt()?->lessThanOrEqualTo(Carbon::now()) ?? false)
            ->each(function (Raffle $raffle) use (&$cancelled): void {
                try {
                    $this->cancelRaffle->handle($raffle);
                    $cancelled++;
                } catch (RaffleNotCancellable) {
                    // it got its result, or was cancelled, between the search and the cancellation
                }
            });

        return $cancelled;
    }
}
