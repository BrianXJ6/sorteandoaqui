<?php

namespace Database\Factories;

use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    /**
     * Define the model's default state: a reservation of one number that is still held.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'raffle_id' => Raffle::factory()->active(),
            'token' => Str::random(40),
            'buyer_name' => fake()->name(),
            'buyer_email' => fake()->unique()->safeEmail(),
            'buyer_phone' => null,
            'status' => PurchaseStatus::Reserved,
            'quantity' => 1,
            'amount_cents' => 500,
            'expires_at' => Carbon::now()->addHour(),
            'refunded_at' => null,
        ];
    }

    /**
     * Indicate that the buyer said the payment was made and the organizer has to check it.
     */
    public function underReview(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PurchaseStatus::UnderReview,
            'expires_at' => null,
            'reported_at' => Carbon::now(),
        ]);
    }

    /**
     * Indicate that the purchase was paid.
     */
    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PurchaseStatus::Paid,
            'expires_at' => null,
        ]);
    }

    /**
     * Indicate that the organizer recorded that the money of the purchase was given back.
     */
    public function refunded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PurchaseStatus::Refunded,
            'expires_at' => null,
            'refunded_at' => Carbon::now(),
        ]);
    }

    /**
     * Indicate that the reservation expired and gave its numbers back.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PurchaseStatus::Expired,
            'expires_at' => Carbon::now()->subHour(),
        ]);
    }
}
