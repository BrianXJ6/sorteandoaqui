<?php

namespace App\Actions\Raffles;

use App\DTOs\Raffles\RafflePrizesDto;
use App\Enums\Raffles\RafflePrizeKind;
use App\Enums\Raffles\RaffleTier;
use App\Exceptions\Raffles\DuplicateBonusNumber;
use App\Exceptions\Raffles\ExtraPrizesNotAllowed;
use App\Exceptions\Raffles\RaffleFieldsLocked;
use App\Exceptions\Raffles\RaffleNumbersNotSet;
use App\Exceptions\Raffles\TooManyExtraPrizes;
use App\Exceptions\Tickets\NumberOutOfRange;
use App\Models\Raffle;
use App\Models\RafflePrize;
use Illuminate\Support\Facades\DB;

class UpdateRafflePrizesAction
{
    /**
     * Replace the extra prizes of a draft: the bonus numbers, which reward whoever buys them, the places of the ranking of buyers,
     * and when the bonus numbers are revealed. They belong to the Basic and Advanced tiers, so the numbers must be set first and a
     * Free raffle refuses them. Each bonus number must exist in the raffle and appear once, and there are limits on how many
     * prizes a raffle can have. The prizes lock when the raffle is published, since they are part of its structure.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Raffles\RafflePrizesDto $dto
     *
     * @return \App\Models\Raffle
     *
     * @throws \App\Exceptions\Raffles\RaffleFieldsLocked
     * @throws \App\Exceptions\Raffles\RaffleNumbersNotSet
     * @throws \App\Exceptions\Raffles\ExtraPrizesNotAllowed
     * @throws \App\Exceptions\Raffles\TooManyExtraPrizes
     * @throws \App\Exceptions\Raffles\DuplicateBonusNumber
     * @throws \App\Exceptions\Tickets\NumberOutOfRange
     */
    public function handle(Raffle $raffle, RafflePrizesDto $dto): Raffle
    {
        return DB::transaction(function () use ($raffle, $dto): Raffle {
            $raffle = $raffle->reloadLocked();

            if (! $raffle->isDraft()) {
                throw new RaffleFieldsLocked('prizes');
            }

            if ($raffle->total_numbers === null || $raffle->tier === null) {
                throw new RaffleNumbersNotSet();
            }

            if ($raffle->tier === RaffleTier::Free) {
                throw new ExtraPrizesNotAllowed();
            }

            $this->check($raffle, $dto);

            $raffle->extraPrizes()->delete();

            foreach ($dto->bonusNumbers as $bonus) {
                $this->create($raffle, RafflePrizeKind::BonusNumber, $bonus['name'], number: $bonus['number']);
            }

            foreach (array_values($dto->rankingPrizes) as $index => $name) {
                $this->create($raffle, RafflePrizeKind::BuyerRanking, $name, position: $index + 1);
            }

            $raffle->forceFill(['bonus_reveal' => $dto->bonusReveal])->save();

            return $raffle;
        });
    }

    /**
     * Check the limits, the range and the repetition of the numbers of the prizes.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Raffles\RafflePrizesDto $dto
     *
     * @return void
     */
    private function check(Raffle $raffle, RafflePrizesDto $dto): void
    {
        if (count($dto->bonusNumbers) > RafflePrize::MAX_BONUS_NUMBERS || count($dto->rankingPrizes) > RafflePrize::MAX_RANKING_PLACES) {
            throw new TooManyExtraPrizes();
        }

        $seen = [];

        foreach ($dto->bonusNumbers as $bonus) {
            if ($bonus['number'] < Raffle::FIRST_NUMBER || $bonus['number'] > $raffle->lastNumber()) {
                throw new NumberOutOfRange(
                    (string) $bonus['number'],
                    $raffle->formatNumber(Raffle::FIRST_NUMBER),
                    $raffle->formatNumber($raffle->lastNumber()),
                    'bonus',
                );
            }

            if (isset($seen[$bonus['number']])) {
                throw new DuplicateBonusNumber();
            }

            $seen[$bonus['number']] = true;
        }
    }

    /**
     * Create one extra prize of the raffle.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\Enums\Raffles\RafflePrizeKind $kind
     * @param string $name
     * @param int|null $number
     * @param int|null $position
     *
     * @return void
     */
    private function create(Raffle $raffle, RafflePrizeKind $kind, string $name, ?int $number = null, ?int $position = null): void
    {
        $prize = new RafflePrize();
        $prize->forceFill([
            'raffle_id' => $raffle->id,
            'kind' => $kind,
            'name' => $name,
            'number' => $number,
            'position' => $position,
        ])->save();
    }
}
