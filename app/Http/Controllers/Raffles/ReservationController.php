<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Tickets\ReserveNumbersAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Raffles\StoreReservationRequest;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;

class ReservationController extends Controller
{
    /**
     * Reserve what a visitor chose in a raffle that is on sale, with no login, and take them to the page of
     * the purchase, where the payment is. A draft does not exist for the public, and a closed raffle is refused
     * with a message by the action, since someone may have the page open when the result is declared.
     *
     * @param \App\Http\Requests\Raffles\StoreReservationRequest $request
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Tickets\ReserveNumbersAction $reserveNumbers
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(StoreReservationRequest $request, Raffle $raffle, ReserveNumbersAction $reserveNumbers): RedirectResponse
    {
        abort_unless($raffle->isPublic(), 404);

        $purchase = $reserveNumbers->handle($raffle, $request->getDto());

        return to_route('purchases.show', $purchase->token);
    }
}
