<?php

namespace App\Actions\Raffles;

use App\DTOs\Raffles\RaffleDetailsDto;
use App\Exceptions\Raffles\RaffleFieldsLocked;
use App\Models\Raffle;
use Illuminate\Support\Facades\DB;

class UpdateRaffleDetailsAction
{
    /**
     * Change the main prize and the description of the raffle. The description can always be changed,
     * but the prize is part of what buyers are promised, so it is locked when the raffle is published.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Raffles\RaffleDetailsDto $dto
     *
     * @return \App\Models\Raffle
     *
     * @throws \App\Exceptions\Raffles\RaffleFieldsLocked
     */
    public function handle(Raffle $raffle, RaffleDetailsDto $dto): Raffle
    {
        return DB::transaction(function () use ($raffle, $dto): Raffle {
            $raffle = $raffle->reloadLocked();

            if (! $raffle->isDraft() && $raffle->prize_name !== $dto->prizeName) {
                throw new RaffleFieldsLocked('prize_name');
            }

            $raffle->update([
                'prize_name' => $dto->prizeName,
                'description' => $dto->description,
            ]);

            return $raffle;
        });
    }
}
