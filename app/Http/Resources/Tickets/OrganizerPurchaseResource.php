<?php

namespace App\Http\Resources\Tickets;

use App\Enums\Raffles\RaffleStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the organizer sees of a purchase of their raffle in the list of sales. The organizer needs the contact of the
 * buyer to follow the payment and to reach the winner, but never the secret token that opens the page of the buyer.
 * The purchase must come with its tickets and its raffle loaded.
 *
 * @property Purchase $resource
 */
class OrganizerPurchaseResource extends JsonResource
{
    /**
     * Transform the purchase into a row of the list of sales, with what the organizer can do with it.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $purchase = $this->resource;
        $status = $purchase->status;

        return [
            'id' => $purchase->id,
            'buyer_name' => $purchase->buyer_name,
            'buyer_email' => $purchase->buyer_email,
            'buyer_phone' => $purchase->buyer_phone,
            'status' => $status->value,
            'status_label' => $status->label(),
            'quantity' => $purchase->quantity,
            'amount' => Raffle::formatReais($purchase->amount_cents),
            'numbers' => $purchase->tickets
                ->sortBy('number')
                ->map(fn ($ticket): string => $purchase->raffle->formatNumber($ticket->number))
                ->values()
                ->all(),
            'created_at' => $purchase->created_at?->toIso8601String(),
            'reported_at' => $purchase->reported_at?->toIso8601String(),
            'can_confirm' => in_array($status, PurchaseStatus::unpaid(), true),
            'can_reject' => $status === PurchaseStatus::UnderReview,
            'can_release' => $status === PurchaseStatus::Reserved,
            'can_refund' => $status === PurchaseStatus::Paid && in_array($purchase->raffle->status, [RaffleStatus::Active, RaffleStatus::Cancelled], true),
        ];
    }
}
