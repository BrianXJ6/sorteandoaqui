<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Tickets\ReserveNumbersAction;
use App\Enums\Raffles\RaffleStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Raffles\StoreReservationRequest;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;

class ReservationController extends Controller
{
    /**
     * Reserve what a visitor chose in a raffle that is on sale, with no login, and take them to the page of
     * the purchase, where the payment is. A raffle that is not on sale does not exist for the public.
     *
     * @param \App\Http\Requests\Raffles\StoreReservationRequest $request
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Tickets\ReserveNumbersAction $reserveNumbers
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(StoreReservationRequest $request, Raffle $raffle, ReserveNumbersAction $reserveNumbers): RedirectResponse
    {
        abort_unless($raffle->status === RaffleStatus::Active, 404);

        $purchase = $reserveNumbers->handle($raffle, $request->getDto());

        return to_route('purchases.show', $purchase->token);
    }
}
