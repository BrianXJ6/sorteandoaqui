<?php

namespace App\Actions\Tickets;

use App\Enums\Raffles\RaffleStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\PurchaseCannotBeRefunded;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Tickets\PurchaseRefunded;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class RefundPurchaseAction
{
    /**
     * Record that the organizer gave the money of a paid purchase back to the buyer. The platform never moves the money in the PIX
     * mode, so this only registers it: the purchase becomes refunded, the buyer is told by e-mail, and it stops counting as a sale.
     * It is allowed while the raffle is on sale, an exception that the organizer grants at their own will, and after it was
     * cancelled, to keep track of who already got the money back. It is never allowed after the result, because the prizes were
     * already decided. In a raffle that is on sale the numbers go back on sale, and in a cancelled one they stay on the purchase
     * as a record. Recording it twice does nothing and tells nobody again.
     *
     * @param \App\Models\Purchase $purchase
     *
     * @return \App\Models\Purchase
     *
     * @throws \App\Exceptions\Tickets\PurchaseCannotBeRefunded
     */
    public function handle(Purchase $purchase): Purchase
    {
        return DB::transaction(function () use ($purchase): Purchase {
            $raffle = Raffle::query()->whereKey($purchase->raffle_id)->lockForUpdate()->firstOrFail();
            $purchase = $purchase->reloadLocked();

            if ($purchase->status === PurchaseStatus::Refunded) {
                return $purchase;
            }

            if ($purchase->status !== PurchaseStatus::Paid || ! in_array($raffle->status, [RaffleStatus::Active, RaffleStatus::Cancelled], true)) {
                throw new PurchaseCannotBeRefunded();
            }

            if ($raffle->status === RaffleStatus::Active) {
                $purchase->tickets()->delete();
            }

            $purchase->forceFill(['status' => PurchaseStatus::Refunded, 'refunded_at' => Carbon::now()])->save();

            app(AuditTrail::class)->record($purchase, 'refund_recorded', ['status' => PurchaseStatus::Paid->value], ['status' => PurchaseStatus::Refunded->value, 'amount_cents' => $purchase->amount_cents]);

            Notification::route('mail', [$purchase->buyer_email => $purchase->buyer_name])
                ->notify(new PurchaseRefunded($purchase));

            return $purchase;
        });
    }
}
