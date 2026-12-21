<?php

namespace App\Actions\Raffles;

use App\DTOs\Raffles\RaffleDetailsDto;
use App\Models\Company;
use App\Models\Raffle;

class CreateRaffleDraftAction
{
    /**
     * Start the draft of a raffle of the company with the first step: the main prize and its
     * description, and give it the public slug that its link will use. The money of the sales goes to the default receiving account of the company, which
     * can be changed later, and the numbers, the price and the rules are filled in the next steps.
     *
     * @param \App\Models\Company $company
     * @param \App\DTOs\Raffles\RaffleDetailsDto $dto
     *
     * @return \App\Models\Raffle
     */
    public function handle(Company $company, RaffleDetailsDto $dto): Raffle
    {
        $raffle = $company->raffles()->make([
            'prize_name' => $dto->prizeName,
            'description' => $dto->description,
            'receiving_account_id' => $company->receivingAccounts()->where('is_default', true)->value('id'),
        ])->forceFill(['slug' => Raffle::uniqueSlugFor($dto->prizeName)]);

        $raffle->save();

        return $raffle;
    }
}
