<?php

namespace App\Actions\Raffles;

use App\DTOs\Raffles\RaffleRulesDto;
use App\Exceptions\Raffles\RaffleNumbersNotSet;
use App\Exceptions\Raffles\ReservationLimitAboveTotal;
use App\Exceptions\Raffles\ReservationLimitBelowPackage;
use App\Models\Raffle;
use Illuminate\Support\Facades\DB;

class UpdateRaffleRulesAction
{
    /**
     * Set how long a reservation is held, how many numbers a buyer can reserve at the same time and
     * the expected date of the draw, which is the third step. These rules can still be changed after
     * the raffle is published, and they only apply to the new reservations. The limit cannot be bigger
     * than the quantity of numbers, so it needs the second step to be done, and it is checked against
     * the current quantity read under a lock.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Raffles\RaffleRulesDto $dto
     *
     * @return \App\Models\Raffle
     *
     * @throws \App\Exceptions\Raffles\RaffleNumbersNotSet
     * @throws \App\Exceptions\Raffles\ReservationLimitAboveTotal
     */
    public function handle(Raffle $raffle, RaffleRulesDto $dto): Raffle
    {
        return DB::transaction(function () use ($raffle, $dto): Raffle {
            $raffle = $raffle->reloadLocked();

            if ($raffle->total_numbers === null) {
                throw new RaffleNumbersNotSet();
            }

            if ($dto->maxSimultaneousReservations > $raffle->total_numbers) {
                throw new ReservationLimitAboveTotal();
            }

            $biggestPackage = (int) $raffle->packages()->max('quantity');

            if ($dto->maxSimultaneousReservations < $biggestPackage) {
                throw new ReservationLimitBelowPackage(['quantity' => $biggestPackage]);
            }

            $raffle->update([
                'reservation_expiry_hours' => $dto->reservationExpiryHours,
                'max_simultaneous_reservations' => $dto->maxSimultaneousReservations,
                'expected_draw_date' => $dto->expectedDrawDate,
                'is_listed' => $dto->isListed ?? $raffle->is_listed,
            ]);

            return $raffle;
        });
    }
}
