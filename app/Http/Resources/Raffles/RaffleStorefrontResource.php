<?php

namespace App\Http\Resources\Raffles;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Raffle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a buyer sees of a raffle that is on sale or closed. It is the only place that decides it, so the public page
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

        return [
            'slug' => $raffle->slug,
            'status' => $raffle->status->value,
            'prize_name' => $raffle->prize_name,
            'description' => $raffle->description,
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
            'result' => $raffle->isClosed() ? $this->result($raffle) : null,
        ];
    }

    /**
     * Describe the result that the organizer declared: the number that was drawn, who holds it by the short name only,
     * when it was declared and how the draw was done. It never gives the contact of the winner.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return array{winning_number: string, winner: string, drawn_on: string|null, draw_note: string|null}
     */
    private function result(Raffle $raffle): array
    {
        return [
            'winning_number' => $raffle->formatNumber((int) $raffle->winning_number),
            'winner' => $raffle->winnerPurchase->publicBuyerName(),
            'drawn_on' => $raffle->drawn_at?->toDateString(),
            'draw_note' => $raffle->draw_note,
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
                PurchaseStatus::Expired, PurchaseStatus::Released => 'free',
            },
        ], range(Raffle::FIRST_NUMBER, $raffle->lastNumber()));
    }

    /**
     * List the quantities of quotas offered as shortcuts, each one with what it costs at the full price.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return array<int, array{quantity: int, amount: string}>
     */
    private function shortcuts(Raffle $raffle): array
    {
        return array_values(array_map(
            fn (int $quantity): array => [
                'quantity' => $quantity,
                'amount' => Raffle::formatReais($quantity * $raffle->number_price_cents),
            ],
            array_filter(Raffle::DEFAULT_QUOTA_SHORTCUTS, fn (int $quantity): bool => $quantity <= $raffle->total_numbers),
        ));
    }
}
