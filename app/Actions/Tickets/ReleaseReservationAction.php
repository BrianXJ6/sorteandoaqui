<?php

namespace App\Actions\Tickets;

use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\PurchaseCannotBeReleased;
use App\Exceptions\Tickets\PurchaseWasRefunded;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class ReleaseReservationAction
{
    /**
     * Let the organizer release a reservation before its time runs out, which covers what the scheduled release
     * cannot solve in time, such as a buyer who gave up or a suspected fraud. The numbers go back to being free
     * and the quantity stops counting. Only a reservation that was not paid can be released: one under review
     * has a buyer who says that they paid, and that is answered with "not found", and a paid purchase is not
     * given back this way. A reservation that is already released or expired stays as it is. The raffle row is
     * locked before the purchase, in the same order as the other actions.
     *
     * @param \App\Models\Purchase $purchase
     *
     * @return \App\Models\Purchase
     *
     * @throws \App\Exceptions\Tickets\PurchaseCannotBeReleased
     */
    public function handle(Purchase $purchase): Purchase
    {
        return DB::transaction(function () use ($purchase): Purchase {
            Raffle::query()->whereKey($purchase->raffle_id)->lockForUpdate()->firstOrFail();
            $purchase = $purchase->reloadLocked();

            return match ($purchase->status) {
                PurchaseStatus::Released, PurchaseStatus::Expired => $purchase,
                PurchaseStatus::UnderReview, PurchaseStatus::Paid => throw new PurchaseCannotBeReleased(),
                PurchaseStatus::Refunded => throw new PurchaseWasRefunded(),
                PurchaseStatus::Reserved => $this->release($purchase),
            };
        });
    }

    /**
     * Give the numbers of the purchase back and mark it as released.
     *
     * @param \App\Models\Purchase $purchase
     *
     * @return \App\Models\Purchase
     */
    private function release(Purchase $purchase): Purchase
    {
        $purchase->tickets()->delete();
        $purchase->forceFill(['status' => PurchaseStatus::Released, 'expires_at' => null])->save();

        app(AuditTrail::class)->record($purchase, 'reservation_released', ['status' => PurchaseStatus::Reserved->value], ['status' => PurchaseStatus::Released->value]);

        return $purchase;
    }
}
