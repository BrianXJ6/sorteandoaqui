<?php

namespace Tests\Unit\DTOs\Raffles;

use App\DTOs\Raffles\RaffleDetailsDto;
use App\DTOs\Raffles\RaffleNumbersDto;
use App\DTOs\Raffles\RaffleRulesDto;
use App\Enums\Raffles\RaffleModality;
use Tests\TestCase;

class RaffleDtosTest extends TestCase
{
    public function testBuildsTheDetailsFromTheValidatedInput(): void
    {
        $dto = RaffleDetailsDto::from(['prize_name' => 'Cesta de café', 'description' => null]);

        $this->assertSame('Cesta de café', $dto->prizeName);
        $this->assertNull($dto->description);
    }

    public function testConvertsTheNumbersTypesAtTheBorder(): void
    {
        $dto = RaffleNumbersDto::from([
            'total_numbers' => '200',
            'number_price_cents' => '250',
            'modality' => 'random_quotas',
        ]);

        $this->assertSame(200, $dto->totalNumbers);
        $this->assertSame(250, $dto->numberPriceCents);
        $this->assertSame(RaffleModality::RandomQuotas, $dto->modality);
    }

    public function testConvertsTheRulesTypesAtTheBorder(): void
    {
        $dto = RaffleRulesDto::from([
            'reservation_expiry_hours' => '24',
            'max_simultaneous_reservations' => '5',
            'expected_draw_date' => '2027-03-10',
        ]);

        $this->assertSame(24, $dto->reservationExpiryHours);
        $this->assertSame(5, $dto->maxSimultaneousReservations);
        $this->assertSame('2027-03-10', $dto->expectedDrawDate->toDateString());
    }

    public function testAcceptsRulesWithoutAnExpectedDate(): void
    {
        $dto = RaffleRulesDto::from(['reservation_expiry_hours' => 1, 'max_simultaneous_reservations' => 10]);

        $this->assertNull($dto->expectedDrawDate);
    }
}
