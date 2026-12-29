<?php

namespace App\Http\Resources\Raffles;

use App\Models\Raffle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What anyone sees of a raffle in the public showcase: the prize, who organizes it, what a number costs and how it is selling, with the
 * link to its page. It never says who bought what. The raffle must come with its company loaded.
 *
 * @property Raffle $resource
 */
class ShowcaseRaffleResource extends JsonResource
{
    /**
     * Transform the raffle into a card of the showcase.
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
            'prize_name' => $raffle->prize_name,
            'organizer' => $raffle->company->name,
            'photo_url' => $raffle->photos()->first()?->url(),
            'url' => route('raffles.public', $raffle->slug),
            'number_price' => Raffle::formatReais((int) $raffle->number_price_cents),
            'modality_label' => $raffle->modality?->label(),
            'total_numbers' => $availability['total'],
            'available' => $availability['available'],
            'percent_sold' => $availability['total'] > 0 ? intdiv($availability['sold'] * 100, $availability['total']) : 0,
            'expected_draw_date' => $raffle->expected_draw_date?->toDateString(),
        ];
    }
}
