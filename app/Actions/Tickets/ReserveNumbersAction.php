<?php

namespace App\Actions\Tickets;

use App\DTOs\Tickets\ReserveNumbersDto;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\NotEnoughQuotas;
use App\Exceptions\Tickets\NumberOutOfRange;
use App\Exceptions\Tickets\NumbersUnavailable;
use App\Exceptions\Tickets\RaffleNotOnSale;
use App\Exceptions\Tickets\ReservationLimitReached;
use App\Exceptions\Tickets\ReservationTypeMismatch;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Tickets\PurchaseReserved;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class ReserveNumbersAction
{
    /**
     * Reserve what a buyer wants in a raffle that is on sale, for the time that the raffle holds a
     * reservation. A raffle of fixed numbers is reserved by the numbers the buyer chose and a raffle of
     * random quotas by the quantity, whose numbers only exist when the payment is confirmed. It is all or
     * nothing. The raffle row is locked while the availability is checked and the reservation is saved,
     * so two buyers cannot take the same number or the last quotas. The buyer gets an e-mail with the link
     * of the purchase, queued to leave only after the reservation was saved.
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
     * @throws \App\Exceptions\Tickets\NotEnoughQuotas
     */
    public function handle(Raffle $raffle, ReserveNumbersDto $dto): Purchase
    {
        return DB::transaction(function () use ($raffle, $dto): Purchase {
            $raffle = $raffle->reloadLocked();

            if ($raffle->status !== RaffleStatus::Active || $raffle->modality === null || ! $this->accountCanOperate($raffle)) {
                throw new RaffleNotOnSale();
            }

            $purchase = match ($raffle->modality) {
                RaffleModality::FixedNumbers => $this->reserveFixedNumbers($raffle, $dto),
                RaffleModality::RandomQuotas => $this->reserveQuotas($raffle, $dto),
            };

            Notification::route('mail', [$purchase->buyer_email => $purchase->buyer_name])
                ->notify(new PurchaseReserved($purchase));

            return $purchase;
        });
    }

    /**
     * Determine whether the account that organizes the raffle can still operate, since a suspended or blocked account stops
     * selling at once: nobody can reserve its numbers, and the buyer is told that the raffle is not on sale.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return bool
     */
    private function accountCanOperate(Raffle $raffle): bool
    {
        return Company::query()->whereKey($raffle->company_id)->firstOrFail()->canOperate();
    }

    /**
     * Reserve the numbers that the buyer chose. A repeated number counts once.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Tickets\ReserveNumbersDto $dto
     *
     * @return \App\Models\Purchase
     */
    private function reserveFixedNumbers(Raffle $raffle, ReserveNumbersDto $dto): Purchase
    {
        if (empty($dto->numbers)) {
            throw new ReservationTypeMismatch($raffle->modality);
        }

        $numbers = collect($dto->numbers)->map(fn (mixed $number): int => (int) $number)->unique()->sort()->values()->all();

        $this->assertInsideTheRaffle($raffle, $numbers);
        $this->assertWithinTheBuyerLimit($raffle, $dto, count($numbers));
        $this->assertAvailable($raffle, $numbers);

        $purchase = $this->createPurchase($raffle, $dto, count($numbers));

        try {
            $raffle->tickets()->createMany(array_map(
                fn (int $number): array => ['purchase_id' => $purchase->id, 'number' => $number],
                $numbers,
            ));
        } catch (UniqueConstraintViolationException) {
            throw new NumbersUnavailable(
                implode(', ', array_map(fn (int $number): string => $raffle->formatNumber($number), $numbers)),
                count($numbers),
            );
        }

        return $purchase;
    }

    /**
     * Reserve a quantity of random quotas, which holds the quantity without choosing any number yet.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Tickets\ReserveNumbersDto $dto
     *
     * @return \App\Models\Purchase
     */
    private function reserveQuotas(Raffle $raffle, ReserveNumbersDto $dto): Purchase
    {
        if ($dto->quantity === null || $dto->quantity < 1) {
            throw new ReservationTypeMismatch($raffle->modality);
        }

        $this->assertWithinTheBuyerLimit($raffle, $dto, $dto->quantity);

        $available = $raffle->availability()['available'];

        if ($dto->quantity > $available) {
            throw new NotEnoughQuotas($available);
        }

        return $this->createPurchase($raffle, $dto, $dto->quantity);
    }

    /**
     * Fail when the buyer would hold more than the raffle allows at the same time. It counts everything
     * that was not paid yet, the reservations and the purchases under review, of the same e-mail or the
     * same phone in this raffle, so a buyer cannot freeze the stock by reserving and then saying that
     * the payment was made. A buyer without a phone is matched by the e-mail only.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Tickets\ReserveNumbersDto $dto
     * @param int $requested
     *
     * @return void
     *
     * @throws \App\Exceptions\Tickets\ReservationLimitReached
     */
    private function assertWithinTheBuyerLimit(Raffle $raffle, ReserveNumbersDto $dto, int $requested): void
    {
        $email = $this->normalizedEmail($dto);
        $phone = $this->normalizedPhone($dto);

        $held = $raffle->purchases()
            ->whereIn('status', PurchaseStatus::unpaid())
            ->where(fn (Builder $query) => $query
                ->where('buyer_email', $email)
                ->when($phone !== null, fn (Builder $query) => $query->orWhere('buyer_phone', $phone)))
            ->get(['status', 'quantity']);

        $reserved = (int) $held->where('status', PurchaseStatus::Reserved)->sum('quantity');
        $underReview = (int) $held->where('status', PurchaseStatus::UnderReview)->sum('quantity');

        if ($reserved + $underReview + $requested > $raffle->max_simultaneous_reservations) {
            throw new ReservationLimitReached($reserved, $underReview, $raffle->max_simultaneous_reservations);
        }
    }

    /**
     * Get the e-mail of the buyer in the format that is stored and compared: lower case, without spaces.
     *
     * @param \App\DTOs\Tickets\ReserveNumbersDto $dto
     *
     * @return string
     */
    private function normalizedEmail(ReserveNumbersDto $dto): string
    {
        return Str::lower(trim($dto->buyerEmail));
    }

    /**
     * Get the phone of the buyer with its digits only, or null when there is none.
     *
     * @param \App\DTOs\Tickets\ReserveNumbersDto $dto
     *
     * @return string|null
     */
    private function normalizedPhone(ReserveNumbersDto $dto): ?string
    {
        return $dto->buyerPhone === null ? null : (preg_replace('/\D/', '', $dto->buyerPhone) ?: null);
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
     * Save a reserved purchase of the given quantity, with the buyer data in the format that the
     * reservation limit compares: the e-mail in lower case and the phone with its digits only.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Tickets\ReserveNumbersDto $dto
     * @param int $quantity
     *
     * @return \App\Models\Purchase
     */
    private function createPurchase(Raffle $raffle, ReserveNumbersDto $dto, int $quantity): Purchase
    {
        $purchase = $raffle->purchases()->make([
            'buyer_name' => $dto->buyerName,
            'buyer_email' => $this->normalizedEmail($dto),
            'buyer_phone' => $this->normalizedPhone($dto),
            'quantity' => $quantity,
            'amount_cents' => $raffle->modality === RaffleModality::RandomQuotas ? $raffle->priceFor($quantity) : $quantity * $raffle->number_price_cents,
            'expires_at' => Carbon::now()->addHours($raffle->reservation_expiry_hours),
        ])->forceFill([
            'token' => Str::random(40),
            'status' => PurchaseStatus::Reserved,
        ]);

        $purchase->save();

        return $purchase;
    }
}
