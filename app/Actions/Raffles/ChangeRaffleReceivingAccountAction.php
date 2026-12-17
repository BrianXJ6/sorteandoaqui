<?php

namespace App\Actions\Raffles;

use App\Exceptions\Raffles\RaffleFieldsLocked;
use App\Exceptions\Raffles\ReceivingAccountNotInCompany;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use Illuminate\Support\Facades\DB;

class ChangeRaffleReceivingAccountAction
{
    /**
     * Choose the receiving account where the money of the raffle sales goes. The account has to be one
     * of the company that organizes the raffle, so a raffle can never send the money to another company,
     * and it can only be changed while the raffle is a draft, because once it is published buyers are
     * already paying to that account.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\Models\ReceivingAccount $account
     *
     * @return \App\Models\Raffle
     *
     * @throws \App\Exceptions\Raffles\ReceivingAccountNotInCompany
     * @throws \App\Exceptions\Raffles\RaffleFieldsLocked
     */
    public function handle(Raffle $raffle, ReceivingAccount $account): Raffle
    {
        return DB::transaction(function () use ($raffle, $account): Raffle {
            $raffle = $raffle->reloadLocked();

            if ($account->company_id !== $raffle->company_id) {
                throw new ReceivingAccountNotInCompany();
            }

            if (! $raffle->isDraft()) {
                throw new RaffleFieldsLocked('receiving_account_id');
            }

            $raffle->update(['receiving_account_id' => $account->id]);

            return $raffle;
        });
    }
}
