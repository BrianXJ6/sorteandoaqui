<?php

namespace App\Http\Resources\Tickets;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Tickets\PurchaseStatus;
use App\Http\Resources\Raffles\RaffleResultResource;
use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a buyer sees of their own purchase, opened by the secret link. It says nothing about other buyers, but for the
 * public result of the raffle, once it is closed, and whether this purchase is the one that won.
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
                'is_cancelled' => $raffle->isCancelled(),
                'result' => $raffle->isClosed() ? [
                    ...RaffleResultResource::make($raffle)->resolve($request),
                    'won' => $raffle->winner_purchase_id === $purchase->id,
                    'extra_prizes_won' => $purchase->wonExtraPrizes()->orderBy('id')->pluck('name')->all(),
                ] : null,
            ],
            'numbers' => $purchase->tickets()
                ->orderBy('number')
                ->pluck('number')
                ->map(fn (int $number): string => $raffle->formatNumber($number))
                ->all(),
            'payment_paused' => $purchase->status === PurchaseStatus::Reserved && ! $raffle->company->canOperate(),
            'numbers_after_payment' => $raffle->modality === RaffleModality::RandomQuotas
                && $purchase->status !== PurchaseStatus::Paid,
        ];
    }
}
