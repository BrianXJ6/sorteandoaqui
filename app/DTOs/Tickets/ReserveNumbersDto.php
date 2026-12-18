<?php

namespace App\DTOs\Tickets;

use Spatie\LaravelData\Data;

class ReserveNumbersDto extends Data
{
    /**
     * Create the DTO. A raffle of fixed numbers is reserved by the numbers the buyer chose, and a raffle
     * of random quotas by the quantity of quotas.
     *
     * @param string $buyerName
     * @param string $buyerEmail
     * @param string|null $buyerPhone
     * @param array<int, int>|null $numbers
     * @param int|null $quantity
     *
     * @return void
     */
    public function __construct(
        public readonly string $buyerName,
        public readonly string $buyerEmail,
        public readonly ?string $buyerPhone = null,
        public readonly ?array $numbers = null,
        public readonly ?int $quantity = null,
    ) {
    }
}
