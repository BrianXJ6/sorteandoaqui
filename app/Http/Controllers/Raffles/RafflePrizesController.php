<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Raffles\UpdateRafflePrizesAction;
use App\Enums\Raffles\BonusReveal;
use App\Enums\Raffles\RafflePrizeKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Raffles\UpdateRafflePrizesRequest;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\RafflePrize;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RafflePrizesController extends Controller
{
    /**
     * Show the extra prizes of a raffle: a form while it is a draft of the Basic or Advanced tier, and the list once it is
     * published, when they are locked. A Free raffle has none, and the screen says so.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     *
     * @return \Inertia\Response
     */
    public function edit(Company $company, Raffle $raffle): Response
    {
        Gate::authorize('update', $raffle);

        $prizes = $raffle->extraPrizes()->orderBy('number')->orderBy('position')->get();

        return Inertia::render('raffles/prizes', [
            'company' => $company->only(['name', 'slug']),
            'raffle' => [
                'id' => $raffle->id,
                'prize_name' => $raffle->prize_name,
                'is_draft' => $raffle->isDraft(),
                'allowed' => $raffle->tier !== null && $raffle->tier->value !== 'free',
                'first_number' => $raffle->total_numbers === null ? null : $raffle->formatNumber(Raffle::FIRST_NUMBER),
                'last_number' => $raffle->total_numbers === null ? null : $raffle->formatNumber((int) $raffle->lastNumber()),
                'bonus_reveal' => $raffle->bonus_reveal->value,
            ],
            'bonus' => $prizes->where('kind', RafflePrizeKind::BonusNumber)
                ->map(fn (RafflePrize $prize): array => ['number' => $raffle->formatNumber((int) $prize->number), 'name' => $prize->name])
                ->values()
                ->all(),
            'ranking' => $prizes->where('kind', RafflePrizeKind::BuyerRanking)->sortBy('position')->pluck('name')->values()->all(),
            'reveals' => array_map(
                fn (BonusReveal $reveal): array => ['value' => $reveal->value, 'label' => $reveal->label()],
                BonusReveal::cases(),
            ),
            'limits' => ['bonus' => RafflePrize::MAX_BONUS_NUMBERS, 'ranking' => RafflePrize::MAX_RANKING_PLACES],
        ]);
    }

    /**
     * Save the extra prizes of the draft and go back to its review.
     *
     * @param \App\Http\Requests\Raffles\UpdateRafflePrizesRequest $request
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Raffles\UpdateRafflePrizesAction $updatePrizes
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(UpdateRafflePrizesRequest $request, Company $company, Raffle $raffle, UpdateRafflePrizesAction $updatePrizes): RedirectResponse
    {
        $updatePrizes->handle($raffle, $request->getDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.draft_saved')]);

        return to_route('company.raffles.show', [$company, $raffle]);
    }
}
