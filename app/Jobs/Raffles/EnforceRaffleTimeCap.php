<?php

namespace App\Jobs\Raffles;

use App\Actions\Raffles\CancelRafflesPastTheTimeCapAction;
use App\Actions\Raffles\WarnRafflesNearTheTimeCapAction;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EnforceRaffleTimeCap implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Warn the raffles that are near the time limit and cancel the ones that passed it. It is unique, so a slow run is not repeated on top of itself.
     *
     * @param \App\Actions\Raffles\WarnRafflesNearTheTimeCapAction $warn
     * @param \App\Actions\Raffles\CancelRafflesPastTheTimeCapAction $cancel
     *
     * @return void
     */
    public function handle(WarnRafflesNearTheTimeCapAction $warn, CancelRafflesPastTheTimeCapAction $cancel): void
    {
        $warn->handle();
        $cancel->handle();
    }
}
