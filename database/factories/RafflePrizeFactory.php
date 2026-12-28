<?php

namespace Database\Factories;

use App\Enums\Raffles\RafflePrizeKind;
use App\Models\Raffle;
use App\Models\RafflePrize;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RafflePrize>
 */
class RafflePrizeFactory extends Factory
{
    /**
     * Define the model's default state: a bonus number.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'raffle_id' => Raffle::factory(),
            'kind' => RafflePrizeKind::BonusNumber,
            'name' => fake()->words(2, true),
            'number' => fake()->unique()->numberBetween(0, 9),
            'position' => null,
            'winner_purchase_id' => null,
        ];
    }

    /**
     * Indicate that the prize is a bonus number, with its number.
     */
    public function bonus(int $number): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => RafflePrizeKind::BonusNumber,
            'number' => $number,
            'position' => null,
        ]);
    }

    /**
     * Indicate that the prize is a place of the ranking of buyers.
     */
    public function ranking(int $position): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => RafflePrizeKind::BuyerRanking,
            'number' => null,
            'position' => $position,
        ]);
    }
}
