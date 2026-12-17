<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Raffles\PublishRaffleAction;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class PublishRaffleController extends Controller
{
    /**
     * Publish the raffle and go back to its review, which then says that it is on air.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Raffles\PublishRaffleAction $publishRaffle
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function __invoke(Company $company, Raffle $raffle, PublishRaffleAction $publishRaffle): RedirectResponse
    {
        Gate::authorize('publish', $raffle);

        $publishRaffle->handle($raffle);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.published')]);

        return to_route('company.raffles.show', [$company, $raffle]);
    }
}
