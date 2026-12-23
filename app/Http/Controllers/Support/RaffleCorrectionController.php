<?php

namespace App\Http\Controllers\Support;

use App\Actions\Raffles\CorrectPublishedRaffleAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Support\CorrectRaffleRequest;
use App\Http\Resources\Raffles\SupportRaffleResource;
use App\Models\Raffle;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use OwenIt\Auditing\Models\Audit;

class RaffleCorrectionController extends Controller
{
    /**
     * Show the form that corrects the locked fields of a raffle, with the corrections that were already made to it, who made
     * them, when and why.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return \Inertia\Response
     */
    public function edit(Raffle $raffle): Response
    {
        Gate::authorize('correct', $raffle);

        $raffle->load('company');

        return Inertia::render('support/raffle-correction', [
            'raffle' => [
                ...SupportRaffleResource::make($raffle)->resolve(),
                'number_price_input' => $raffle->number_price_cents === null ? '' : number_format($raffle->number_price_cents / 100, 2, ',', ''),
            ],
            'corrections' => Audit::query()
                ->where('auditable_type', $raffle->getMorphClass())
                ->where('auditable_id', $raffle->getKey())
                ->where('event', 'support_correction')
                ->with('user')
                ->latest('id')
                ->limit(10)
                ->get()
                ->map(function (Audit $audit): array {
                    $user = $audit->getRelation('user');

                    return [
                        'who' => $user instanceof User ? $user->name : null,
                        'when' => $audit->created_at?->toIso8601String(),
                        'before' => $audit->old_values,
                        'after' => collect($audit->new_values)->except('reason')->all(),
                        'reason' => $audit->new_values['reason'] ?? null,
                    ];
                })
                ->all(),
            'limits' => [
                'prize_name' => Raffle::PRIZE_NAME_MAX_LENGTH,
                'reason' => Raffle::CORRECTION_REASON_MAX_LENGTH,
            ],
        ]);
    }

    /**
     * Correct the locked fields of a raffle and go back to the list.
     *
     * @param \App\Http\Requests\Support\CorrectRaffleRequest $request
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Raffles\CorrectPublishedRaffleAction $correctPublishedRaffle
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(CorrectRaffleRequest $request, Raffle $raffle, CorrectPublishedRaffleAction $correctPublishedRaffle): RedirectResponse
    {
        $correctPublishedRaffle->handle($raffle, $request->getDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.correction.done')]);

        return to_route('support.raffles.index');
    }
}
