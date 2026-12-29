<?php

namespace App\Http\Controllers\Raffles;

use App\Http\Controllers\Controller;
use App\Http\Resources\Raffles\RaffleStorefrontResource;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RafflePreviewController extends Controller
{
    /**
     * Show the organizer the raffle exactly as the buyer will see it, with the same page and the same data
     * as the public one, plus a notice that it is a preview. It works for a draft too, as long as the
     * numbers and the price were filled in, because without them there is nothing to show yet.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     *
     * @return \Inertia\Response|\Illuminate\Http\RedirectResponse
     */
    public function __invoke(Company $company, Raffle $raffle): Response|RedirectResponse
    {
        Gate::authorize('view', $raffle);

        if ($raffle->tier === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('raffles.preview_needs_numbers')]);

            return to_route('company.raffles.numbers.edit', [$company, $raffle]);
        }

        return Inertia::render('raffles/public', [
            'raffle' => RaffleStorefrontResource::make($raffle->load('company'))->resolve(),
            'preview' => true,
            'reportReasons' => [],
        ]);
    }
}
