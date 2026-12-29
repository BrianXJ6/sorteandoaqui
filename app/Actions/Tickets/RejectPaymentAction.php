<?php

namespace App\Actions\Tickets;

use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\PaymentNotReported;
use App\Exceptions\Tickets\PurchaseAlreadyPaid;
use App\Exceptions\Tickets\PurchaseWasRefunded;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Tickets\PaymentNotFound;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class RejectPaymentAction
{
    /**
     * Register that the organizer looked for the payment of a purchase under review and did not find it. The
     * numbers go back to being free and the buyer is told by e-mail, queued to leave only after this was saved,
     * so they can talk to the organizer if they did pay. It answers only a purchase under review: a reservation
     * the buyer did not report is released instead, a paid purchase is not undone, and one that was already
     * released stays as it is, without a second e-mail. The raffle row is locked before the purchase.
     *
     * @param \App\Models\Purchase $purchase
     *
     * @return \App\Models\Purchase
     *
     * @throws \App\Exceptions\Tickets\PaymentNotReported
     * @throws \App\Exceptions\Tickets\PurchaseAlreadyPaid
     */
    public function handle(Purchase $purchase): Purchase
    {
        return DB::transaction(function () use ($purchase): Purchase {
            Raffle::query()->whereKey($purchase->raffle_id)->lockForUpdate()->firstOrFail();
            $purchase = $purchase->reloadLocked();

            return match ($purchase->status) {
                PurchaseStatus::Released, PurchaseStatus::Expired => $purchase,
                PurchaseStatus::Paid => throw new PurchaseAlreadyPaid(),
                PurchaseStatus::Refunded => throw new PurchaseWasRefunded(),
                PurchaseStatus::Reserved => throw new PaymentNotReported(),
                PurchaseStatus::UnderReview => $this->reject($purchase),
            };
        });
    }

    /**
     * Give the numbers back, mark the purchase as released and tell the buyer.
     *
     * @param \App\Models\Purchase $purchase
     *
     * @return \App\Models\Purchase
     */
    private function reject(Purchase $purchase): Purchase
    {
        $purchase->tickets()->delete();
        $purchase->forceFill(['status' => PurchaseStatus::Released, 'expires_at' => null])->save();

        app(AuditTrail::class)->record($purchase, 'payment_not_found', ['status' => PurchaseStatus::UnderReview->value], ['status' => PurchaseStatus::Released->value]);

        Notification::route('mail', [$purchase->buyer_email => $purchase->buyer_name])
            ->notify(new PaymentNotFound($purchase));

        return $purchase;
    }
}
