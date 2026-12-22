<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Raffles\RegisterRaffleResultAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Raffles\RegisterRaffleResultRequest;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class RegisterRaffleResultController extends Controller
{
    /**
     * Register the number that the organizer drew outside the platform and close the raffle.
     *
     * @param \App\Http\Requests\Raffles\RegisterRaffleResultRequest $request
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Raffles\RegisterRaffleResultAction $registerRaffleResult
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function __invoke(RegisterRaffleResultRequest $request, Company $company, Raffle $raffle, RegisterRaffleResultAction $registerRaffleResult): RedirectResponse
    {
        $registerRaffleResult->handle($raffle, $request->getDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.sales.result_registered')]);

        return to_route('company.raffles.sales', [$company, $raffle]);
    }
}
