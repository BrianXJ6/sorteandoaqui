<?php

namespace App\Http\Resources\Raffles;

use App\Enums\Raffles\RaffleStatus;
use App\Models\Raffle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the support sees of a raffle: enough to attend the organizer and to correct the fields that the raffle locks, and nothing
 * financial. It gives no sales, no amount collected, no buyers and no receiving account, which the business rules keep from the
 * support. The price of a number is here because it is one of the fields that the support corrects. The raffle must come with
 * its company loaded.
 *
 * @property Raffle $resource
 */
class SupportRaffleResource extends JsonResource
{
    /**
     * Transform the raffle into a row of the support list.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $raffle = $this->resource;

        return [
            'id' => $raffle->id,
            'prize_name' => $raffle->prize_name,
            'slug' => $raffle->slug,
            'status' => $raffle->status->value,
            'status_label' => $raffle->status->label(),
            'tier_label' => $raffle->tier?->label(),
            'modality_label' => $raffle->modality?->label(),
            'total_numbers' => $raffle->total_numbers,
            'number_price' => $raffle->number_price_cents === null ? null : Raffle::formatReais($raffle->number_price_cents),
            'company_name' => $raffle->company->name,
            'company_status_label' => $raffle->company->status->label(),
            'published_at' => $raffle->published_at?->toIso8601String(),
            'open_reports' => (int) ($raffle->getAttributes()['open_reports_count'] ?? 0),
            'can_correct' => $raffle->status === RaffleStatus::Active,
        ];
    }
}
