<?php

namespace App\Actions\Payments;

use App\Enums\Payments\ActivationChargeStatus;
use App\Exceptions\Payments\PaymentGatewayUnavailable;
use App\Models\ActivationCharge;
use Illuminate\Support\Carbon;

class ReconcileActivationChargesAction
{
    /**
     * Create the action.
     *
     * @param \App\Actions\Payments\ConfirmActivationPaymentAction $confirm
     *
     * @return void
     */
    public function __construct(private readonly ConfirmActivationPaymentAction $confirm)
    {
    }

    /**
     * Check again the charges that can still be paid, which is the safety net for a notification that never came: the
     * gateway does not send one for the test credentials, and a real one can be lost. The ones that are pending and
     * the ones that were cancelled by a change of the amount are checked while their PIX is still valid, a little
     * more than its time, and the pending ones that went past it are closed. A gateway that fails stops nothing,
     * since the next run tries again. It returns how many charges were found paid in this run.
     *
     * @return int
     */
    public function handle(): int
    {
        $paid = 0;

        ActivationCharge::query()
            ->whereIn('status', [ActivationChargeStatus::Pending, ActivationChargeStatus::Cancelled])
            ->whereNotNull('gateway_payment_id')
            ->where('created_at', '>=', Carbon::now()->subHours(StartActivationChargeAction::VALIDITY_HOURS + 1))
            ->each(function (ActivationCharge $charge) use (&$paid): void {
                try {
                    $result = $this->confirm->handle((string) $charge->gateway_payment_id);
                } catch (PaymentGatewayUnavailable) {
                    return;
                }

                if ($result?->status === ActivationChargeStatus::Paid) {
                    $paid++;
                }
            });

        return $paid;
    }
}
