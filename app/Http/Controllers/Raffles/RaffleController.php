<?php

namespace App\Http\Controllers\Raffles;

use App\Enums\Payments\PixKeyType;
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
                'modality_label' => $raffle->modality?->label(),
                'tier_label' => $raffle->tier?->label(),
                'number_price' => $raffle->number_price_cents === null ? null : $this->formatReais($raffle->number_price_cents),
                'potential_revenue' => $raffle->potentialRevenueCents() === null ? null : $this->formatReais($raffle->potentialRevenueCents()),
                'expected_draw_date' => $raffle->expected_draw_date?->toDateString(),
                'receiving_account_id' => $account?->id,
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

    /**
     * Format an amount in cents as reais with a comma, to be shown.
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
