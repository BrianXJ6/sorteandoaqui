<?php

namespace Database\Factories;

use App\Models\Purchase;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    /**
     * Define the model's default state: a number of the raffle of its purchase.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_id' => Purchase::factory(),
            'raffle_id' => fn (array $attributes) => Purchase::query()->whereKey($attributes['purchase_id'])->value('raffle_id'),
            'number' => fake()->unique()->numberBetween(0, 1_000_000),
        ];
    }
}
