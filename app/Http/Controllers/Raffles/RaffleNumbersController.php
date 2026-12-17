<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Raffles\UpdateRaffleNumbersAction;
use App\Enums\Raffles\RaffleModality;
use App\Http\Controllers\Controller;
use App\Http\Requests\Raffles\UpdateRaffleNumbersRequest;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RaffleNumbersController extends Controller
{
    /**
     * Show the second step, where the quantity of numbers, the price of a number and the modality
     * are given, with the tier and the potential revenue that follow from them.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     *
     * @return \Inertia\Response
     */
    public function edit(Company $company, Raffle $raffle): Response
    {
        Gate::authorize('update', $raffle);

        return Inertia::render('raffles/numbers', [
            'company' => $company->only(['name', 'slug']),
            'raffle' => [
                'id' => $raffle->id,
                'total_numbers' => $raffle->total_numbers,
                'number_price' => $raffle->number_price_cents === null ? null : $this->formatReais($raffle->number_price_cents),
                'modality' => $raffle->modality?->value,
                'tier_label' => $raffle->tier?->label(),
                'potential_revenue' => $raffle->tier === null ? null : $this->formatReais($raffle->total_numbers * $raffle->number_price_cents),
                'locked' => ! $raffle->isDraft(),
            ],
            'modalities' => array_map(
                fn (RaffleModality $modality): array => ['value' => $modality->value, 'label' => $modality->label()],
                RaffleModality::cases(),
            ),
        ]);
    }

    /**
     * Set the quantity of numbers, the price of a number and the modality of the raffle, and go on to
     * the next step.
     *
     * @param \App\Http\Requests\Raffles\UpdateRaffleNumbersRequest $request
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Raffles\UpdateRaffleNumbersAction $updateRaffleNumbers
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(
        UpdateRaffleNumbersRequest $request,
        Company $company,
        Raffle $raffle,
        UpdateRaffleNumbersAction $updateRaffleNumbers,
    ): RedirectResponse {
        $updateRaffleNumbers->handle($raffle, $request->getDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.draft_saved')]);

        return to_route('company.raffles.rules.edit', [$company, $raffle]);
    }

    /**
     * Format an amount in cents as reais with a comma, to be shown and typed again.
     *
     * @param int $cents
     *
     * @return string
     */
    private function formatReais(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.');
    }
}
