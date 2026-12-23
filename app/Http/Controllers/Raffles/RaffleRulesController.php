<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Raffles\UpdateRaffleRulesAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Raffles\UpdateRaffleRulesRequest;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RaffleRulesController extends Controller
{
    /**
     * Show the third step, where the reservation rules and the expected date of the draw are given.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     *
     * @return \Inertia\Response
     */
    public function edit(Company $company, Raffle $raffle): Response
    {
        Gate::authorize('update', $raffle);

        return Inertia::render('raffles/rules', [
            'company' => $company->only(['name', 'slug']),
            'raffle' => [
                ...$raffle->only(['id', 'total_numbers', 'reservation_expiry_hours', 'max_simultaneous_reservations']),
                'expected_draw_date' => $raffle->expected_draw_date?->toDateString(),
                'is_listed' => $raffle->is_listed,
            ],
            'limits' => [
                'min_expiry_hours' => Raffle::MIN_RESERVATION_EXPIRY_HOURS,
                'max_expiry_hours' => Raffle::MAX_RESERVATION_EXPIRY_HOURS,
            ],
        ]);
    }

    /**
     * Set the reservation rules and the expected date of the draw of the raffle and go on to the review.
     *
     * @param \App\Http\Requests\Raffles\UpdateRaffleRulesRequest $request
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Raffles\UpdateRaffleRulesAction $updateRaffleRules
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(
        UpdateRaffleRulesRequest $request,
        Company $company,
        Raffle $raffle,
        UpdateRaffleRulesAction $updateRaffleRules,
    ): RedirectResponse {
        $updateRaffleRules->handle($raffle, $request->getDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.draft_saved')]);

        return to_route('company.raffles.show', [$company, $raffle]);
    }
}
