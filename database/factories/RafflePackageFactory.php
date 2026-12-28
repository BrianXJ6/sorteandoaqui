<?php

namespace Database\Factories;

use App\Models\Raffle;
use App\Models\RafflePackage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RafflePackage>
 */
class RafflePackageFactory extends Factory
{
    /**
     * Define the model's default state: a shortcut of 10 quotas at the full price.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'raffle_id' => Raffle::factory(),
            'quantity' => 10,
            'total_cents' => null,
        ];
    }

    /**
     * Indicate the quantity of the package and, when it is a promotion, its total value.
     */
    public function of(int $quantity, ?int $totalCents = null): static
    {
        return $this->state(fn (array $attributes) => [
            'quantity' => $quantity,
            'total_cents' => $totalCents,
        ]);
    }
}
