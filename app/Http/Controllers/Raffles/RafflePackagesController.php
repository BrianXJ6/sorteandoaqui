<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Raffles\UpdateRafflePackagesAction;
use App\Enums\Raffles\RaffleModality;
use App\Http\Controllers\Controller;
use App\Http\Requests\Raffles\UpdateRafflePackagesRequest;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\RafflePackage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RafflePackagesController extends Controller
{
    /**
     * Show the packages of quotas of a raffle: a form while it is a draft of random quotas, and the list once it is published, when they
     * are locked. A raffle of fixed numbers has none, and the screen says so.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     *
     * @return \Inertia\Response
     */
    public function edit(Company $company, Raffle $raffle): Response
    {
        Gate::authorize('update', $raffle);

        return Inertia::render('raffles/packages', [
            'company' => $company->only(['name', 'slug']),
            'raffle' => [
                'id' => $raffle->id,
                'prize_name' => $raffle->prize_name,
                'is_draft' => $raffle->isDraft(),
                'allowed' => $raffle->modality === RaffleModality::RandomQuotas,
                'total_numbers' => $raffle->total_numbers,
                'number_price' => $raffle->number_price_cents === null ? null : Raffle::formatReais($raffle->number_price_cents),
                'max_simultaneous_reservations' => $raffle->max_simultaneous_reservations,
            ],
            'packages' => $raffle->packages()->orderBy('quantity')->get()
                ->map(fn (RafflePackage $package): array => [
                    'quantity' => $package->quantity,
                    'total' => $package->total_cents === null ? '' : Raffle::formatReais($package->total_cents),
                    'price' => Raffle::formatReais($package->priceCents($raffle)),
                    'is_promotion' => $package->isPromotion($raffle),
                ])
                ->all(),
            'limits' => ['packages' => RafflePackage::MAX_PACKAGES, 'min_quantity' => RafflePackage::MIN_QUANTITY],
        ]);
    }

    /**
     * Save the packages of the draft and go back to its review.
     *
     * @param \App\Http\Requests\Raffles\UpdateRafflePackagesRequest $request
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Raffles\UpdateRafflePackagesAction $updatePackages
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(UpdateRafflePackagesRequest $request, Company $company, Raffle $raffle, UpdateRafflePackagesAction $updatePackages): RedirectResponse
    {
        $updatePackages->handle($raffle, $request->getDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.draft_saved')]);

        return to_route('company.raffles.show', [$company, $raffle]);
    }
}
