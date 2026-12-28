<?php

namespace App\Jobs\Payments;

use App\Actions\Payments\ReconcileActivationChargesAction;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReconcileActivationCharges implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Check again the charges that can still be paid. It is unique, so a slow run is not repeated on top of itself.
     *
     * @param \App\Actions\Payments\ReconcileActivationChargesAction $reconcile
     *
     * @return void
     */
    public function handle(ReconcileActivationChargesAction $reconcile): void
    {
        $reconcile->handle();
    }
}
