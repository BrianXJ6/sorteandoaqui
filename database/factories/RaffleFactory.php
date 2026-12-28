<?php

namespace Database\Factories;

use App\Enums\Raffles\BonusReveal;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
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
            'is_listed' => true,
            'bonus_reveal' => BonusReveal::Immediate,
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
     * Indicate that the organizer cancelled the raffle, which was on sale before.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => RaffleStatus::Cancelled,
            'published_at' => Carbon::now()->subDay(),
            'cancelled_at' => Carbon::now(),
        ]);
    }

    /**
     * Indicate that the result was declared: the raffle is closed and a paid purchase holds the number that was
     * drawn, so the raffle is consistent. The number is 3 unless told otherwise.
     */
    public function closed(int $winningNumber = 3): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => RaffleStatus::Closed,
            'published_at' => Carbon::now()->subDay(),
            'drawn_at' => Carbon::now(),
            'draw_note' => 'Loteria Federal',
        ])->afterCreating(function (Raffle $raffle) use ($winningNumber): void {
            $purchase = Purchase::factory()->paid()->for($raffle)->create(['quantity' => 1]);
            Ticket::factory()->for($purchase)->create(['number' => $winningNumber]);

            $raffle->forceFill(['winning_number' => $winningNumber, 'winner_purchase_id' => $purchase->id])->save();
        });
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
