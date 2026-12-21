<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Tickets\ReleaseReservationAction;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ReleaseReservationController extends Controller
{
    /**
     * Release a reservation that was not paid, before its time runs out.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Models\Purchase $purchase
     * @param \App\Actions\Tickets\ReleaseReservationAction $releaseReservation
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function __invoke(Company $company, Raffle $raffle, Purchase $purchase, ReleaseReservationAction $releaseReservation): RedirectResponse
    {
        Gate::authorize('manageSales', $raffle);

        $releaseReservation->handle($purchase);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.sales.reservation_released')]);

        return back();
    }
}
