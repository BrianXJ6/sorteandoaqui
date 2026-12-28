<?php

namespace App\Jobs\Payments;

use App\Actions\Payments\ConfirmActivationPaymentAction;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ConfirmActivationPayment implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * How many times the job tries when the gateway fails before it is given up.
     */
    public int $tries = 5;

    /**
     * Create the job, for the payment that a notification announced. Only the id travels, since the gateway is
     * asked for everything else.
     *
     * @param string $gatewayPaymentId
     *
     * @return void
     */
    public function __construct(public readonly string $gatewayPaymentId)
    {
    }

    /**
     * Get the id that makes the job unique, so a notification that is sent again while the first one is still in the
     * queue does not queue a second job for the same payment.
     *
     * @return string
     */
    public function uniqueId(): string
    {
        return $this->gatewayPaymentId;
    }

    /**
     * Get the seconds to wait before each new try when the gateway fails.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    /**
     * Check the payment with the gateway and publish the raffle if it was paid.
     *
     * @param \App\Actions\Payments\ConfirmActivationPaymentAction $confirm
     *
     * @return void
     */
    public function handle(ConfirmActivationPaymentAction $confirm): void
    {
        $confirm->handle($this->gatewayPaymentId);
    }
}
