<?php

namespace App\Actions\Raffles;

use App\DTOs\Raffles\RaffleNumbersDto;
use App\Enums\Raffles\BonusReveal;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RafflePrizeKind;
use App\Enums\Raffles\RaffleTier;
use App\Exceptions\Raffles\ModalityNotAllowed;
use App\Exceptions\Raffles\RaffleFieldsLocked;
use App\Models\Raffle;
use App\Models\RafflePackage;
use Illuminate\Support\Facades\DB;

class UpdateRaffleNumbersAction
{
    /**
     * Set the quantity of numbers, the price of a number and the modality of a draft, which is the
     * second step. The tier comes from the potential revenue and always follows these values, and the
     * modality has to be one that the quantity and the tier allow. The limit of reservations of a
     * buyer cannot be bigger than the quantity of numbers, so it is lowered when the quantity drops
     * below it. These fields are locked when the raffle is published.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Raffles\RaffleNumbersDto $dto
     *
     * @return \App\Models\Raffle
     *
     * @throws \App\Exceptions\Raffles\RaffleFieldsLocked
     * @throws \App\Exceptions\Raffles\ModalityNotAllowed
     */
    public function handle(Raffle $raffle, RaffleNumbersDto $dto): Raffle
    {
        return DB::transaction(function () use ($raffle, $dto): Raffle {
            $raffle = $raffle->reloadLocked();

            if (! $raffle->isDraft()) {
                throw new RaffleFieldsLocked('total_numbers');
            }

            $tier = RaffleTier::classify($dto->totalNumbers, $dto->numberPriceCents);

            if (! in_array($dto->modality, RaffleModality::allowedFor($dto->totalNumbers, $tier), true)) {
                throw new ModalityNotAllowed();
            }

            $raffle->fill([
                'modality' => $dto->modality,
                'total_numbers' => $dto->totalNumbers,
                'number_price_cents' => $dto->numberPriceCents,
                'max_simultaneous_reservations' => min($raffle->max_simultaneous_reservations, $dto->totalNumbers),
            ]);
            $raffle->forceFill(['tier' => $tier])->save();

            $this->dropPrizesThatNoLongerFit($raffle);
            $this->adjustPackages($raffle);

            return $raffle;
        });
    }

    /**
     * Take away the extra prizes that stopped making sense after the numbers changed: all of them when the raffle became Free,
     * which has none, and the bonus numbers that are past the last number of the raffle. The organizer sees what is left on
     * the screen of the prizes.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return void
     */
    private function dropPrizesThatNoLongerFit(Raffle $raffle): void
    {
        if ($raffle->tier === RaffleTier::Free) {
            $raffle->extraPrizes()->delete();
            $raffle->forceFill(['bonus_reveal' => BonusReveal::Immediate])->save();

            return;
        }

        $raffle->extraPrizes()
            ->where('kind', RafflePrizeKind::BonusNumber)
            ->where('number', '>', (int) $raffle->lastNumber())
            ->delete();
    }

    /**
     * Fit the packages to the new numbers: all of them go away when the raffle is not of random quotas any more, the ones bigger than the
     * raffle go away, and a promotion that now costs more than the full price becomes a plain shortcut.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return void
     */
    private function adjustPackages(Raffle $raffle): void
    {
        if ($raffle->modality !== RaffleModality::RandomQuotas) {
            $raffle->packages()->delete();

            return;
        }

        $raffle->packages()->where('quantity', '>', (int) $raffle->total_numbers)->delete();

        $raffle->packages()->get()
            ->filter(fn (RafflePackage $package): bool => $package->total_cents !== null && $package->total_cents > $package->quantity * (int) $raffle->number_price_cents)
            ->each(fn (RafflePackage $package) => $package->forceFill(['total_cents' => null])->save());
    }
}
