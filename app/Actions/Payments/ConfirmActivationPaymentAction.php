<?php

namespace App\Actions\Payments;

use App\Actions\Raffles\PublishRaffleAction;
use App\Enums\Payments\ActivationChargeStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Models\ActivationCharge;
use App\Models\Raffle;
use App\Services\MercadoPago\MercadoPagoClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ConfirmActivationPaymentAction
{
    /**
     * Create the action.
     *
     * @param \App\Services\MercadoPago\MercadoPagoClient $gateway
     * @param \App\Actions\Raffles\PublishRaffleAction $publishRaffle
     *
     * @return void
     */
    public function __construct(
        private readonly MercadoPagoClient $gateway,
        private readonly PublishRaffleAction $publishRaffle,
    ) {
    }

    /**
     * Find out whether the PIX of an activation fee was paid and, if it was, publish the raffle. The notification
     * that brought the payment id is never trusted: the gateway is asked for the payment, and it only counts when its
     * reference and its amount are the ones of the charge. It is safe to run any number of times for the same
     * payment, since a charge that is already paid is not asked about again and is never paid twice. A paid charge
     * is kept even when the raffle cannot be published yet, for example because the numbers changed to a bigger
     * fee or the company has no receiving account any more, and then the organizer publishes it later without
     * paying again. A payment that the gateway reports as cancelled or refused, or a PIX that went past its time,
     * closes the charge. A payment that is not one of ours is ignored, and a failure of the gateway is thrown so
     * the job tries again.
     *
     * @param string $gatewayPaymentId
     *
     * @return \App\Models\ActivationCharge|null the charge as it is after the check, or null when the payment is not one of ours
     *
     * @throws \App\Exceptions\Payments\PaymentGatewayUnavailable
     */
    public function handle(string $gatewayPaymentId): ?ActivationCharge
    {
        $charge = ActivationCharge::query()->where('gateway_payment_id', $gatewayPaymentId)->first();

        if ($charge === null) {
            return null;
        }

        if ($charge->status === ActivationChargeStatus::Paid) {
            return $charge;
        }

        $payment = $this->gateway->findPayment($gatewayPaymentId);

        if ($payment->reference !== $charge->reference || $payment->amountCents !== $charge->amount_cents) {
            Log::warning('A payment does not match its activation charge.', ['charge_id' => $charge->id]);

            return $charge;
        }

        if ($payment->isApproved()) {
            return $this->markAsPaid($charge);
        }

        if ($charge->status === ActivationChargeStatus::Pending && ($payment->isClosedWithoutPayment() || ! $charge->expires_at->isFuture())) {
            $charge->forceFill([
                'status' => $charge->expires_at->isFuture() ? ActivationChargeStatus::Cancelled : ActivationChargeStatus::Expired,
            ])->save();
        }

        return $charge;
    }

    /**
     * Mark the charge as paid once, with the charge locked, and then try to publish the raffle outside that
     * transaction, so the payment stays recorded even when the publication is refused.
     *
     * @param \App\Models\ActivationCharge $charge
     *
     * @return \App\Models\ActivationCharge
     */
    private function markAsPaid(ActivationCharge $charge): ActivationCharge
    {
        $justPaid = DB::transaction(function () use ($charge): bool {
            $locked = $charge->reloadLocked();

            if ($locked->status === ActivationChargeStatus::Paid) {
                return false;
            }

            $locked->forceFill(['status' => ActivationChargeStatus::Paid, 'paid_at' => Carbon::now()])->save();

            return true;
        });

        $charge->refresh();

        if ($justPaid) {
            $this->publish($charge);
        }

        return $charge;
    }

    /**
     * Publish the raffle that was paid for. A raffle that cannot be published now stays a draft with its payment kept.
     *
     * @param \App\Models\ActivationCharge $charge
     *
     * @return void
     */
    private function publish(ActivationCharge $charge): void
    {
        try {
            $this->publishRaffle->handle(Raffle::query()->findOrFail($charge->raffle_id));
        } catch (BusinessRuleViolation $violation) {
            Log::info('An activation fee was paid but the raffle was not published.', [
                'charge_id' => $charge->id,
                'reason' => $violation::class,
            ]);
        }
    }
}
