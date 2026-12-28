<?php

namespace App\Actions\Raffles;

use App\DTOs\Raffles\RafflePackagesDto;
use App\Enums\Raffles\RaffleModality;
use App\Exceptions\Raffles\DuplicatePackageQuantity;
use App\Exceptions\Raffles\PackageAboveReservationLimit;
use App\Exceptions\Raffles\PackagePriceAboveFull;
use App\Exceptions\Raffles\PackageQuantityOutOfRange;
use App\Exceptions\Raffles\PackagesNeedRandomQuotas;
use App\Exceptions\Raffles\RaffleFieldsLocked;
use App\Exceptions\Raffles\RaffleNumbersNotSet;
use App\Exceptions\Raffles\TooManyPackages;
use App\Models\Raffle;
use App\Models\RafflePackage;
use Illuminate\Support\Facades\DB;

class UpdateRafflePackagesAction
{
    /**
     * Replace the packages of quotas of a draft. They are the buttons of the public page and, when a package has a total value lower
     * than the quantity times the price, a promotion. They exist only in raffles of random quotas, and since they are a rule of price they
     * lock when the raffle is published. A package has at least two quotas and at most all of them, a quantity appears once, a total value
     * can be lower than the full price but never higher, and the biggest package must fit in the limit of reservations of a buyer, which the
     * organizer raises in the rules if needed. There are at most 8 packages.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Raffles\RafflePackagesDto $dto
     *
     * @return \App\Models\Raffle
     *
     * @throws \App\Exceptions\Raffles\RaffleFieldsLocked
     * @throws \App\Exceptions\Raffles\RaffleNumbersNotSet
     * @throws \App\Exceptions\Raffles\PackagesNeedRandomQuotas
     * @throws \App\Exceptions\Raffles\TooManyPackages
     * @throws \App\Exceptions\Raffles\PackageQuantityOutOfRange
     * @throws \App\Exceptions\Raffles\DuplicatePackageQuantity
     * @throws \App\Exceptions\Raffles\PackagePriceAboveFull
     * @throws \App\Exceptions\Raffles\PackageAboveReservationLimit
     */
    public function handle(Raffle $raffle, RafflePackagesDto $dto): Raffle
    {
        return DB::transaction(function () use ($raffle, $dto): Raffle {
            $raffle = $raffle->reloadLocked();

            if (! $raffle->isDraft()) {
                throw new RaffleFieldsLocked('packages');
            }

            if ($raffle->total_numbers === null || $raffle->number_price_cents === null) {
                throw new RaffleNumbersNotSet();
            }

            if ($raffle->modality !== RaffleModality::RandomQuotas) {
                throw new PackagesNeedRandomQuotas();
            }

            $this->check($raffle, $dto);

            $raffle->packages()->delete();

            foreach ($dto->packages as $package) {
                $row = new RafflePackage();
                $row->forceFill([
                    'raffle_id' => $raffle->id,
                    'quantity' => $package['quantity'],
                    'total_cents' => $package['total_cents'],
                ])->save();
            }

            return $raffle;
        });
    }

    /**
     * Check the rules of the packages against the raffle.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Raffles\RafflePackagesDto $dto
     *
     * @return void
     */
    private function check(Raffle $raffle, RafflePackagesDto $dto): void
    {
        if (count($dto->packages) > RafflePackage::MAX_PACKAGES) {
            throw new TooManyPackages();
        }

        $seen = [];

        foreach ($dto->packages as $package) {
            $quantity = $package['quantity'];

            if ($quantity < RafflePackage::MIN_QUANTITY || $quantity > $raffle->total_numbers) {
                throw new PackageQuantityOutOfRange(['min' => RafflePackage::MIN_QUANTITY, 'max' => $raffle->total_numbers]);
            }

            if (isset($seen[$quantity])) {
                throw new DuplicatePackageQuantity();
            }

            $seen[$quantity] = true;

            $fullCents = $quantity * (int) $raffle->number_price_cents;

            if ($package['total_cents'] !== null && $package['total_cents'] > $fullCents) {
                throw new PackagePriceAboveFull(['quantity' => $quantity, 'full' => Raffle::formatReais($fullCents)]);
            }
        }

        if ($seen !== [] && max(array_keys($seen)) > $raffle->max_simultaneous_reservations) {
            throw new PackageAboveReservationLimit(['quantity' => max(array_keys($seen)), 'limit' => $raffle->max_simultaneous_reservations]);
        }
    }
}
