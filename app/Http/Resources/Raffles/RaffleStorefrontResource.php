<?php

namespace App\Http\Resources\Raffles;

use App\Enums\Raffles\BonusReveal;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RafflePrizeKind;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Raffle;
use App\Models\RafflePackage;
use App\Models\RafflePhoto;
use App\Models\RafflePrize;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * What a buyer sees of a raffle that is on sale or closed, or that is unavailable while its account is suspended or blocked. It is the only place that decides it, so the public page
 * and the preview shown to the organizer cannot differ. It never says who bought what.
 *
 * @property Raffle $resource
 */
class RaffleStorefrontResource extends JsonResource
{
    /**
     * Transform the raffle into what the public page shows. The raffle has to be complete, with its numbers
     * and price, and with its company and, once it is closed, its winner purchase.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $raffle = $this->resource;
        $availability = $raffle->availability();
        $operates = $raffle->company->canOperate();

        return [
            'slug' => $raffle->slug,
            'status' => $operates ? $raffle->status->value : 'unavailable',
            'prize_name' => $raffle->prize_name,
            'description' => $raffle->description,
            'photos' => $raffle->photos()->get()->map(fn (RafflePhoto $photo): string => $photo->url())->all(),
            'organizer' => $raffle->company->name,
            'number_price' => Raffle::formatReais($raffle->number_price_cents),
            'modality' => $raffle->modality->value,
            'progress' => [
                ...$availability,
                'percent_sold' => intdiv($availability['sold'] * 100, $availability['total']),
            ],
            'numbers' => $raffle->modality === RaffleModality::FixedNumbers ? $this->numbers($raffle) : null,
            'shortcuts' => $raffle->modality === RaffleModality::RandomQuotas ? $this->shortcuts($raffle) : null,
            'rules' => [
                'reservation_expiry_hours' => $raffle->reservation_expiry_hours,
                'max_simultaneous_reservations' => $raffle->max_simultaneous_reservations,
            ],
            'expected_draw_date' => $raffle->expected_draw_date?->toDateString(),
            'result' => $operates && $raffle->isClosed() ? RaffleResultResource::make($raffle)->resolve($request) : null,
            'extra_prizes' => $this->extraPrizes($raffle, $operates),
        ];
    }

    /**
     * List every number of a raffle of fixed numbers with its state: free, reserved, under review or sold.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return array<int, array{number: int, label: string, state: string}>
     */
    private function numbers(Raffle $raffle): array
    {
        $states = $raffle->numberStates();

        return array_map(fn (int $number): array => [
            'number' => $number,
            'label' => $raffle->formatNumber($number),
            'state' => match ($states[$number] ?? null) {
                null => 'free',
                PurchaseStatus::Reserved => 'reserved',
                PurchaseStatus::UnderReview => 'under_review',
                PurchaseStatus::Paid => 'sold',
                PurchaseStatus::Expired, PurchaseStatus::Released, PurchaseStatus::Refunded => 'free',
            },
        ], range(Raffle::FIRST_NUMBER, $raffle->lastNumber()));
    }

    /**
     * Get the buttons of quantity of a raffle of quotas. They are the packages of the organizer, with the promotional ones saying how much
     * the quantity would cost without the promotion, or the usual +10, +50 and +100 at the full price when there is none, leaving out
     * the ones that are bigger than the raffle.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return array<int, array{quantity: int, amount: string, full_amount: string|null, is_promotion: bool}>
     */
    private function shortcuts(Raffle $raffle): array
    {
        $packages = $raffle->packages()->orderBy('quantity')->get();

        if ($packages->isEmpty()) {
            $packages = collect(Raffle::DEFAULT_QUOTA_SHORTCUTS)
                ->filter(fn (int $quantity): bool => $quantity <= $raffle->total_numbers)
                ->map(fn (int $quantity): RafflePackage => (new RafflePackage())->forceFill(['quantity' => $quantity, 'total_cents' => null]));
        }

        return $packages->map(function (RafflePackage $package) use ($raffle): array {
            $promotion = $package->isPromotion($raffle);

            return [
                'quantity' => $package->quantity,
                'amount' => Raffle::formatReais($package->priceCents($raffle)),
                'full_amount' => $promotion ? Raffle::formatReais($package->quantity * (int) $raffle->number_price_cents) : null,
                'is_promotion' => $promotion,
            ];
        })->values()->all();
    }

    /**
     * Describe the extra prizes, or null when the raffle has none. The bonus numbers follow the choice of the organizer: with the
     * immediate reveal a number shows up as soon as it is sold and paid, with the reveal at the close nothing shows up until the raffle
     * closes, and all of them show up then, the ones nobody bought without a winner. The places of the ranking are always listed, and
     * the winners only when the raffle is closed and the account can operate. A winner is the short name, never anything else.
     *
     * @param \App\Models\Raffle $raffle
     * @param bool $operates
     *
     * @return array<string, mixed>|null
     */
    private function extraPrizes(Raffle $raffle, bool $operates): ?array
    {
        $prizes = $raffle->extraPrizes()->with('winnerPurchase')->orderBy('id')->get();

        if ($prizes->isEmpty()) {
            return null;
        }

        $closed = $operates && $raffle->isClosed();
        $bonus = $prizes->where('kind', RafflePrizeKind::BonusNumber)->sortBy('number')->values();
        $holders = $closed || $raffle->bonus_reveal !== BonusReveal::Immediate
            ? collect()
            : $this->paidHolders($raffle, $bonus->pluck('number')->all());

        $revealed = $bonus
            ->filter(fn (RafflePrize $prize): bool => $closed || $holders->has($prize->number))
            ->map(fn (RafflePrize $prize): array => [
                'number' => $raffle->formatNumber((int) $prize->number),
                'name' => $prize->name,
                'winner' => $closed ? $prize->winnerPurchase?->publicBuyerName() : $holders->get($prize->number)?->publicBuyerName(),
            ])
            ->values();

        return [
            'bonus_reveal' => $raffle->bonus_reveal->value,
            'bonus' => $revealed->all(),
            'bonus_hidden' => $bonus->count() - $revealed->count(),
            'ranking' => $prizes->where('kind', RafflePrizeKind::BuyerRanking)->sortBy('position')->map(fn (RafflePrize $prize): array => [
                'position' => $prize->position,
                'name' => $prize->name,
                'winner' => $closed ? $prize->winnerPurchase?->publicBuyerName() : null,
            ])->values()->all(),
        ];
    }

    /**
     * Get the purchase that holds each of the given numbers in a paid purchase, by number.
     *
     * @param \App\Models\Raffle $raffle
     * @param array<int, int|null> $numbers
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Purchase>
     */
    private function paidHolders(Raffle $raffle, array $numbers): Collection
    {
        return $raffle->tickets()
            ->whereIn('number', $numbers)
            ->whereHas('purchase', fn ($query) => $query->where('status', PurchaseStatus::Paid))
            ->with('purchase')
            ->get()
            ->mapWithKeys(fn (Ticket $ticket): array => [$ticket->number => $ticket->purchase]);
    }
}
