<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Raffles\CancelRaffleAction;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CancelRaffleController extends Controller
{
    /**
     * Cancel a raffle that is on sale and go back to its sales, where the organizer finds who paid, to give the money back.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Raffles\CancelRaffleAction $cancelRaffle
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function __invoke(Company $company, Raffle $raffle, CancelRaffleAction $cancelRaffle): RedirectResponse
    {
        Gate::authorize('cancel', $raffle);

        $cancelRaffle->handle($raffle);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.sales.cancelled')]);

        return to_route('company.raffles.sales', [$company, $raffle]);
    }
}
