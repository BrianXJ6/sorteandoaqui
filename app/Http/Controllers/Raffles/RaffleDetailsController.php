<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Raffles\CreateRaffleDraftAction;
use App\Actions\Raffles\UpdateRaffleDetailsAction;
use App\Enums\Raffles\RaffleStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Raffles\StoreRaffleRequest;
use App\Http\Requests\Raffles\UpdateRaffleDetailsRequest;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\RafflePhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RaffleDetailsController extends Controller
{
    /**
     * Show the first step of the creation, where the main prize and its description are given.
     *
     * @param \App\Models\Company $company
     *
     * @return \Inertia\Response
     */
    public function create(Company $company): Response
    {
        Gate::authorize('create', [Raffle::class, $company]);

        return Inertia::render('raffles/details', [
            'company' => $company->only(['name', 'slug']),
            'raffle' => null,
        ]);
    }

    /**
     * Start the draft of a raffle and go on to the second step.
     *
     * @param \App\Http\Requests\Raffles\StoreRaffleRequest $request
     * @param \App\Models\Company $company
     * @param \App\Actions\Raffles\CreateRaffleDraftAction $createRaffleDraft
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(
        StoreRaffleRequest $request,
        Company $company,
        CreateRaffleDraftAction $createRaffleDraft,
    ): RedirectResponse {
        $raffle = $createRaffleDraft->handle($company, $request->getDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.draft_saved')]);

        return to_route('company.raffles.numbers.edit', [$company, $raffle]);
    }

    /**
     * Show the first step of a raffle that already exists.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     *
     * @return \Inertia\Response
     */
    public function edit(Company $company, Raffle $raffle): Response
    {
        Gate::authorize('update', $raffle);

        return Inertia::render('raffles/details', [
            'company' => $company->only(['name', 'slug']),
            'raffle' => [
                ...$raffle->only(['id', 'prize_name', 'description']),
                'prize_locked' => ! $raffle->isDraft(),
                'photos' => $raffle->photos()->get()->map(fn (RafflePhoto $photo): array => ['id' => $photo->id, 'url' => $photo->url()])->all(),
                'photos_open' => in_array($raffle->status, [RaffleStatus::Draft, RaffleStatus::Active], true),
                'photo_limit' => RafflePhoto::MAX_PER_RAFFLE,
            ],
        ]);
    }

    /**
     * Change the prize and the description of a raffle and go on to the second step.
     *
     * @param \App\Http\Requests\Raffles\UpdateRaffleDetailsRequest $request
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Raffles\UpdateRaffleDetailsAction $updateRaffleDetails
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(
        UpdateRaffleDetailsRequest $request,
        Company $company,
        Raffle $raffle,
        UpdateRaffleDetailsAction $updateRaffleDetails,
    ): RedirectResponse {
        $updateRaffleDetails->handle($raffle, $request->getDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.draft_saved')]);

        return to_route('company.raffles.numbers.edit', [$company, $raffle]);
    }
}
