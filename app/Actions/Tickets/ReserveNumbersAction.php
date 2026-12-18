<?php

namespace App\Actions\Tickets;

use App\DTOs\Tickets\ReserveNumbersDto;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\NumberOutOfRange;
use App\Exceptions\Tickets\NumbersUnavailable;
use App\Exceptions\Tickets\RaffleNotOnSale;
use App\Exceptions\Tickets\ReservationTypeMismatch;
use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReserveNumbersAction
{
    /**
     * Reserve the numbers that a buyer chose in a raffle of fixed numbers, for the time that the raffle
     * holds a reservation. It is all or nothing: if any of the numbers is taken, none is reserved and
     * the buyer is told which ones. The raffle row is locked while the numbers are checked and saved, so
     * two buyers cannot get the same number, and the database refuses a repeated number as a last barrier.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Tickets\ReserveNumbersDto $dto
     *
     * @return \App\Models\Purchase
     *
     * @throws \App\Exceptions\Tickets\RaffleNotOnSale
     * @throws \App\Exceptions\Tickets\ReservationTypeMismatch
     * @throws \App\Exceptions\Tickets\NumberOutOfRange
     * @throws \App\Exceptions\Tickets\NumbersUnavailable
     */
    public function handle(Raffle $raffle, ReserveNumbersDto $dto): Purchase
    {
        return DB::transaction(function () use ($raffle, $dto): Purchase {
            $raffle = $raffle->reloadLocked();

            if ($raffle->status !== RaffleStatus::Active) {
                throw new RaffleNotOnSale();
            }

            if ($raffle->modality !== RaffleModality::FixedNumbers || empty($dto->numbers)) {
                throw new ReservationTypeMismatch($raffle->modality);
            }

            $numbers = collect($dto->numbers)->map(fn (mixed $number): int => (int) $number)->unique()->sort()->values();

            $this->assertInsideTheRaffle($raffle, $numbers->all());
            $this->assertAvailable($raffle, $numbers->all());

            return $this->save($raffle, $dto, $numbers->all());
        });
    }

    /**
     * Fail when a number is not one of the numbers of the raffle.
     *
     * @param \App\Models\Raffle $raffle
     * @param array<int, int> $numbers
     *
     * @return void
     *
     * @throws \App\Exceptions\Tickets\NumberOutOfRange
     */
    private function assertInsideTheRaffle(Raffle $raffle, array $numbers): void
    {
        foreach ($numbers as $number) {
            if ($number < Raffle::FIRST_NUMBER || $number > $raffle->lastNumber()) {
                throw new NumberOutOfRange(
                    (string) $number,
                    $raffle->formatNumber(Raffle::FIRST_NUMBER),
                    $raffle->formatNumber($raffle->lastNumber()),
                );
            }
        }
    }

    /**
     * Fail when any of the numbers is already held by another purchase, reserved, under review or paid.
     *
     * @param \App\Models\Raffle $raffle
     * @param array<int, int> $numbers
     *
     * @return void
     *
     * @throws \App\Exceptions\Tickets\NumbersUnavailable
     */
    private function assertAvailable(Raffle $raffle, array $numbers): void
    {
        $taken = $raffle->tickets()->whereIn('number', $numbers)->orderBy('number')->pluck('number');

        if ($taken->isNotEmpty()) {
            throw new NumbersUnavailable(
                $taken->map(fn (int $number): string => $raffle->formatNumber($number))->implode(', '),
                $taken->count(),
            );
        }
    }

    /**
     * Save the purchase and the numbers it holds, turning the refusal of the database for a repeated
     * number into the same error that the check gives.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Tickets\ReserveNumbersDto $dto
     * @param array<int, int> $numbers
     *
     * @return \App\Models\Purchase
     *
     * @throws \App\Exceptions\Tickets\NumbersUnavailable
     */
    private function save(Raffle $raffle, ReserveNumbersDto $dto, array $numbers): Purchase
    {
        $purchase = $raffle->purchases()->make([
            'buyer_name' => $dto->buyerName,
            'buyer_email' => Str::lower(trim($dto->buyerEmail)),
            'buyer_phone' => $dto->buyerPhone === null ? null : (preg_replace('/\D/', '', $dto->buyerPhone) ?: null),
            'quantity' => count($numbers),
            'amount_cents' => count($numbers) * $raffle->number_price_cents,
            'expires_at' => Carbon::now()->addHours($raffle->reservation_expiry_hours),
        ])->forceFill([
            'token' => Str::random(40),
            'status' => PurchaseStatus::Reserved,
        ]);

        try {
            $purchase->save();
            $raffle->tickets()->createMany(array_map(
                fn (int $number): array => ['purchase_id' => $purchase->id, 'number' => $number],
                $numbers,
            ));
        } catch (UniqueConstraintViolationException) {
            throw new NumbersUnavailable(implode(', ', array_map(fn (int $number): string => $raffle->formatNumber($number), $numbers)), count($numbers));
        }

        return $purchase;
    }
}
