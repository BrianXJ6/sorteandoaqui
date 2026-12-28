<?php

namespace App\Http\Controllers\Raffles;

use App\Enums\Payments\PixKeyType;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleTier;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RaffleController extends Controller
{
    /**
     * Show the review of the raffle: what was filled in, where the money goes and the button to publish.
     * It is the screen that comes after the three steps, and it still shows the raffle once published.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     *
     * @return \Inertia\Response
     */
    public function show(Company $company, Raffle $raffle): Response
    {
        Gate::authorize('view', $raffle);

        $account = $raffle->receivingAccount ?? $company->receivingAccounts()->where('is_default', true)->first();

        return Inertia::render('raffles/show', [
            'company' => $company->only(['name', 'slug']),
            'raffle' => [
                ...$raffle->only(['id', 'prize_name', 'description', 'total_numbers', 'reservation_expiry_hours', 'max_simultaneous_reservations']),
                'is_draft' => $raffle->isDraft(),
                'is_closed' => $raffle->isClosed(),
                'is_cancelled' => $raffle->isCancelled(),
                'modality_label' => $raffle->modality?->label(),
                'tier_label' => $raffle->tier?->label(),
                'number_price' => $raffle->number_price_cents === null ? null : Raffle::formatReais($raffle->number_price_cents),
                'potential_revenue' => $raffle->potentialRevenueCents() === null ? null : Raffle::formatReais($raffle->potentialRevenueCents()),
                'expected_draw_date' => $raffle->expected_draw_date?->toDateString(),
                'receiving_account_id' => $account?->id,
                'can_preview' => $raffle->tier !== null,
                'has_packages' => $raffle->modality === RaffleModality::RandomQuotas,
                'can_have_extra_prizes' => $raffle->tier !== null && $raffle->tier !== RaffleTier::Free,
                'activation_fee' => $raffle->activationFeeCents() ? Raffle::formatReais($raffle->activationFeeCents()) : null,
                'activation_fee_is_paid' => $raffle->activationFeeIsPaid(),
                'public_url' => $raffle->isDraft() ? null : route('raffles.public', $raffle->slug),
            ],
            'accounts' => $company->receivingAccounts()
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get()
                ->map(fn (ReceivingAccount $account): array => $account->only(['id', 'name']))
                ->all(),
            'canManageAccounts' => Gate::allows('create', [ReceivingAccount::class, $company]),
            'pixKeyTypes' => array_map(
                fn (PixKeyType $type): array => ['value' => $type->value, 'label' => $type->label()],
                PixKeyType::cases(),
            ),
        ]);
    }
}
