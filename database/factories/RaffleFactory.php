<?php

namespace Database\Factories;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @extends Factory<Raffle>
 */
class RaffleFactory extends Factory
{
    /**
     * Define the model's default state: a complete draft that is eligible for the Free tier.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'receiving_account_id' => null,
            'slug' => fn () => Str::lower(Str::random(12)),
            'prize_name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'status' => RaffleStatus::Draft,
            'modality' => RaffleModality::FixedNumbers,
            'total_numbers' => 10,
            'number_price_cents' => 500,
            'tier' => RaffleTier::Free,
            'expected_draw_date' => null,
            'published_at' => null,
        ];
    }

    /**
     * Indicate that only the first step was filled: the prize and its description.
     */
    public function firstStepOnly(): static
    {
        return $this->state(fn (array $attributes) => [
            'modality' => null,
            'total_numbers' => null,
            'number_price_cents' => null,
            'tier' => null,
        ]);
    }

    /**
     * Indicate that the raffle is published.
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => RaffleStatus::Active,
            'published_at' => Carbon::now(),
        ]);
    }
}
