<?php

namespace App\Actions\Tickets;

use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\PurchaseAlreadyPaid;
use App\Exceptions\Tickets\PurchaseWasRefunded;
use App\Exceptions\Tickets\ReservationExpired;
use App\Exceptions\Tickets\ReservationReleased;
use App\Models\Purchase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportPaymentAction
{
    /**
     * Register that the buyer says the payment was made, which puts the purchase under review until the
     * organizer checks it. The numbers stay held and the reservation stops expiring, because the organizer
     * may take days to check and releasing the numbers of someone who already paid would sell them twice.
     * A reservation whose time ran out but was not released yet is still accepted, since the buyer may
     * have paid in that moment. Reporting it again changes nothing. The purchase is read under a lock so
     * it cannot be paid and released at the same time.
     *
     * @param \App\Models\Purchase $purchase
     *
     * @return \App\Models\Purchase
     *
     * @throws \App\Exceptions\Tickets\PurchaseAlreadyPaid
     * @throws \App\Exceptions\Tickets\ReservationExpired
     * @throws \App\Exceptions\Tickets\ReservationReleased
     */
    public function handle(Purchase $purchase): Purchase
    {
        return DB::transaction(function () use ($purchase): Purchase {
            $purchase = $purchase->reloadLocked();

            return match ($purchase->status) {
                PurchaseStatus::UnderReview => $purchase,
                PurchaseStatus::Paid => throw new PurchaseAlreadyPaid(),
                PurchaseStatus::Expired => throw new ReservationExpired(),
                PurchaseStatus::Released => throw new ReservationReleased(),
                PurchaseStatus::Refunded => throw new PurchaseWasRefunded(),
                PurchaseStatus::Reserved => $this->markUnderReview($purchase),
            };
        });
    }

    /**
     * Put a reserved purchase under review, stop its expiry and write down when the buyer said it was paid,
     * which is where the wait of the organizer starts.
     *
     * @param \App\Models\Purchase $purchase
     *
     * @return \App\Models\Purchase
     */
    private function markUnderReview(Purchase $purchase): Purchase
    {
        $purchase->forceFill([
            'status' => PurchaseStatus::UnderReview,
            'expires_at' => null,
            'reported_at' => Carbon::now(),
        ])->save();

        return $purchase;
    }
}
