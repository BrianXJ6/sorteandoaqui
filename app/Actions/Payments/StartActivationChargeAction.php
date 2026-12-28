<?php

namespace App\Actions\Payments;

use App\Enums\Payments\ActivationChargeStatus;
use App\Enums\Raffles\RaffleTier;
use App\Exceptions\Raffles\ActivationFeeNotRequired;
use App\Exceptions\Raffles\MinimumProfileIncomplete;
use App\Exceptions\Raffles\RaffleAlreadyPublished;
use App\Exceptions\Raffles\RaffleIncomplete;
use App\Models\ActivationCharge;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\User;
use App\Services\MercadoPago\MercadoPagoClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StartActivationChargeAction
{
    /**
     * How long the PIX of the activation fee can be paid, in hours.
     */
    public const VALIDITY_HOURS = 24;

    /**
     * Create the action.
     *
     * @param \App\Services\MercadoPago\MercadoPagoClient $gateway
     *
     * @return void
     */
    public function __construct(private readonly MercadoPagoClient $gateway)
    {
    }

    /**
     * Ask the gateway for the PIX of the activation fee of a draft that is not Free. The same rules of the
     * publication apply: the numbers are set and the company has the minimum profile. A PIX that is still valid
     * for the same amount is given back instead of a second one, so opening the screen again, or two people
     * doing it together, never creates two charges. A PIX that expired is closed and one for a different amount,
     * because the numbers or the price changed, is cancelled, and a new one is asked. The amount is the fee of
     * the band of the raffle at this moment and it is kept on the charge. If the gateway fails, nothing is saved.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\Models\User $payer the person who pays, whose e-mail goes to the gateway
     *
     * @return \App\Models\ActivationCharge
     *
     * @throws \App\Exceptions\Raffles\RaffleAlreadyPublished
     * @throws \App\Exceptions\Raffles\RaffleIncomplete
     * @throws \App\Exceptions\Raffles\MinimumProfileIncomplete
     * @throws \App\Exceptions\Raffles\ActivationFeeNotRequired
     * @throws \App\Exceptions\Payments\PaymentGatewayUnavailable
     */
    public function handle(Raffle $raffle, User $payer): ActivationCharge
    {
        return DB::transaction(function () use ($raffle, $payer): ActivationCharge {
            $company = Company::query()->whereKey($raffle->company_id)->lockForUpdate()->firstOrFail();
            $raffle = $raffle->reloadLocked();

            if (! $raffle->isDraft()) {
                throw new RaffleAlreadyPublished();
            }

            if ($raffle->tier === null) {
                throw new RaffleIncomplete();
            }

            if (! $company->hasMinimumProfile()) {
                throw new MinimumProfileIncomplete();
            }

            if ($raffle->tier === RaffleTier::Free) {
                throw new ActivationFeeNotRequired();
            }

            $amountCents = (int) $raffle->activationFeeCents();

            $reusable = $this->closeTheOnesThatCannotBeReused($raffle, $amountCents);

            return $reusable ?? $this->createCharge($raffle, $payer, $amountCents);
        });
    }

    /**
     * Close the pending charges of the raffle that can no longer be paid, the expired ones and the ones for another
     * amount, and give back the one that is still valid for the amount, if there is any.
     *
     * @param \App\Models\Raffle $raffle
     * @param int $amountCents
     *
     * @return \App\Models\ActivationCharge|null
     */
    private function closeTheOnesThatCannotBeReused(Raffle $raffle, int $amountCents): ?ActivationCharge
    {
        $reusable = null;

        $raffle->activationCharges()->where('status', ActivationChargeStatus::Pending)->get()
            ->each(function (ActivationCharge $charge) use ($amountCents, &$reusable): void {
                if (! $charge->expires_at->isFuture()) {
                    $charge->forceFill(['status' => ActivationChargeStatus::Expired])->save();

                    return;
                }

                if ($charge->amount_cents !== $amountCents) {
                    $charge->forceFill(['status' => ActivationChargeStatus::Cancelled])->save();

                    return;
                }

                $reusable ??= $charge;
            });

        return $reusable;
    }

    /**
     * Ask the gateway for the PIX and keep what it answered.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\Models\User $payer
     * @param int $amountCents
     *
     * @return \App\Models\ActivationCharge
     */
    private function createCharge(Raffle $raffle, User $payer, int $amountCents): ActivationCharge
    {
        $reference = (string) Str::uuid();
        $expiresAt = Carbon::now()->addHours(self::VALIDITY_HOURS);

        $payment = $this->gateway->createPixPayment(
            $amountCents,
            __('payments.activation.description'),
            $payer->email,
            $reference,
            $expiresAt,
        );

        $charge = new ActivationCharge();
        $charge->forceFill([
            'raffle_id' => $raffle->id,
            'reference' => $reference,
            'amount_cents' => $amountCents,
            'status' => ActivationChargeStatus::Pending,
            'gateway_payment_id' => $payment->id,
            'qr_code' => $payment->qrCode,
            'ticket_url' => $payment->ticketUrl,
            'expires_at' => $payment->expiresAt ?? $expiresAt,
        ])->save();

        return $charge;
    }
}
