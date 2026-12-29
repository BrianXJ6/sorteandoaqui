<?php

namespace App\Actions\Tickets;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\NotEnoughQuotas;
use App\Exceptions\Tickets\PurchaseWasRefunded;
use App\Exceptions\Tickets\ReservationExpired;
use App\Exceptions\Tickets\ReservationReleased;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Tickets\PaymentConfirmed;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class MarkPurchaseAsPaidAction
{
    /**
     * How many numbers are saved in each insert when quotas get their numbers.
     */
    private const INSERT_CHUNK_SIZE = 1_000;

    /**
     * Confirm that the purchase was paid, which is the organizer checking the payment. In a raffle of
     * random quotas this is when the system chooses the numbers of the buyer, at random among the numbers
     * that no one holds. The raffle row is locked before the purchase, so two payments confirmed at the
     * same time cannot get the same number, and in the same order as the other actions that need both.
     * A purchase already paid stays as it is, and a reservation that was released cannot be paid because
     * its numbers may already belong to someone else. The buyer gets an e-mail confirming the payment with
     * the numbers, queued to leave only after it was saved, and only when the purchase really changed to paid.
     *
     * @param \App\Models\Purchase $purchase
     *
     * @return \App\Models\Purchase
     *
     * @throws \App\Exceptions\Tickets\ReservationExpired
     * @throws \App\Exceptions\Tickets\ReservationReleased
     * @throws \App\Exceptions\Tickets\NotEnoughQuotas
     */
    public function handle(Purchase $purchase): Purchase
    {
        return DB::transaction(function () use ($purchase): Purchase {
            $raffle = Raffle::query()->whereKey($purchase->raffle_id)->lockForUpdate()->firstOrFail();
            $purchase = $purchase->reloadLocked();

            if ($purchase->status === PurchaseStatus::Paid) {
                return $purchase;
            }

            if ($purchase->status === PurchaseStatus::Expired) {
                throw new ReservationExpired();
            }

            if ($purchase->status === PurchaseStatus::Released) {
                throw new ReservationReleased();
            }

            if ($purchase->status === PurchaseStatus::Refunded) {
                throw new PurchaseWasRefunded();
            }

            if ($raffle->modality === RaffleModality::RandomQuotas) {
                $this->assignRandomNumbers($raffle, $purchase);
            }

            $before = $purchase->status->value;

            $purchase->forceFill(['status' => PurchaseStatus::Paid, 'expires_at' => null])->save();

            app(AuditTrail::class)->record($purchase, 'payment_confirmed', ['status' => $before], ['status' => PurchaseStatus::Paid->value, 'amount_cents' => $purchase->amount_cents]);

            Notification::route('mail', [$purchase->buyer_email => $purchase->buyer_name])
                ->notify(new PaymentConfirmed($purchase));

            return $purchase;
        });
    }

    /**
     * Give the purchase as many numbers as the quotas it bought, chosen at random among the free ones.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\Models\Purchase $purchase
     *
     * @return void
     *
     * @throws \App\Exceptions\Tickets\NotEnoughQuotas
     */
    private function assignRandomNumbers(Raffle $raffle, Purchase $purchase): void
    {
        $taken = array_flip($raffle->tickets()->pluck('number')->all());
        $free = array_values(array_filter(
            range(Raffle::FIRST_NUMBER, $raffle->lastNumber()),
            fn (int $number): bool => ! isset($taken[$number]),
        ));

        if (count($free) < $purchase->quantity) {
            throw new NotEnoughQuotas(count($free));
        }

        $now = Carbon::now();

        foreach (array_chunk(Arr::random($free, $purchase->quantity), self::INSERT_CHUNK_SIZE) as $chunk) {
            $raffle->tickets()->getQuery()->insert(array_map(fn (int $number): array => [
                'raffle_id' => $raffle->id,
                'purchase_id' => $purchase->id,
                'number' => $number,
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }
    }
}
