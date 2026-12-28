<?php

namespace App\Actions\Raffles;

use App\Enums\Raffles\RaffleStatus;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use Illuminate\Support\Carbon;

class ActivateRaffleAction
{
    /**
     * Put a raffle on sale: it becomes active, records when it was published and takes the default receiving
     * account of the company when it has none chosen yet. It only does the effect, so whoever calls it has already
     * checked the rules, with the raffle and the company locked inside its own transaction: the Free tier by the
     * publication and the paid tiers by the confirmation of the activation fee.
     *
     * @param \App\Models\Raffle $raffle the draft that was already checked, locked by the caller
     *
     * @return \App\Models\Raffle
     */
    public function handle(Raffle $raffle): Raffle
    {
        $raffle->forceFill([
            'status' => RaffleStatus::Active,
            'published_at' => Carbon::now(),
            'receiving_account_id' => $raffle->receiving_account_id
                ?? ReceivingAccount::query()->where('company_id', $raffle->company_id)->where('is_default', true)->value('id'),
        ])->save();

        return $raffle;
    }
}
