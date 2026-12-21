<?php

namespace App\Http\Resources\Tickets;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a buyer sees of their own purchase, opened by the secret link. It says nothing about other buyers.
 *
 * @property Purchase $resource
 */
class PurchaseResource extends JsonResource
{
    /**
     * Transform the purchase into what its page shows. The numbers of a raffle of quotas only appear once the
     * purchase is paid, which is when the system chooses them.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $purchase = $this->resource;
        $raffle = $purchase->raffle;

        return [
            'token' => $purchase->token,
            'buyer_name' => $purchase->buyer_name,
            'status' => $purchase->status->value,
            'status_label' => $purchase->status->label(),
            'quantity' => $purchase->quantity,
            'amount' => Raffle::formatReais($purchase->amount_cents),
            'expires_at' => $purchase->expires_at?->toIso8601String(),
            'raffle' => [
                'prize_name' => $raffle->prize_name,
                'organizer' => $raffle->company->name,
                'public_url' => route('raffles.public', $raffle->slug),
            ],
            'numbers' => $purchase->tickets()
                ->orderBy('number')
                ->pluck('number')
                ->map(fn (int $number): string => $raffle->formatNumber($number))
                ->all(),
            'numbers_after_payment' => $raffle->modality === RaffleModality::RandomQuotas
                && $purchase->status !== PurchaseStatus::Paid,
        ];
    }
}
