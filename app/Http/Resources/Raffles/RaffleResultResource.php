<?php

namespace App\Http\Resources\Raffles;

use App\Models\Raffle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What anyone may see of the result of a closed raffle, on its public page and on the page of each purchase: the number
 * that was drawn, who holds it by the short name only, when it was registered and how the draw was done. It is the only
 * place that decides it, and it never gives the contact of the winner.
 *
 * @property Raffle $resource
 */
class RaffleResultResource extends JsonResource
{
    /**
     * Transform the closed raffle into its public result. The raffle has to be closed and have its winner purchase
     * loaded.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return array{winning_number: string, winner: string, drawn_on: string|null, draw_note: string|null}
     */
    public function toArray(Request $request): array
    {
        $raffle = $this->resource;

        return [
            'winning_number' => $raffle->formatNumber((int) $raffle->winning_number),
            'winner' => $raffle->winnerPurchase->publicBuyerName(),
            'drawn_on' => $raffle->drawn_at?->toDateString(),
            'draw_note' => $raffle->draw_note,
        ];
    }
}
