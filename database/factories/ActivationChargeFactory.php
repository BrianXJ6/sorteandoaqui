<?php

namespace Database\Factories;

use App\Enums\Payments\ActivationChargeStatus;
use App\Models\ActivationCharge;
use App\Models\Raffle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @extends Factory<ActivationCharge>
 */
class ActivationChargeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'raffle_id' => Raffle::factory(),
            'reference' => (string) Str::uuid(),
            'amount_cents' => 10_000,
            'status' => ActivationChargeStatus::Pending,
            'gateway_payment_id' => (string) fake()->unique()->numerify('##########'),
            'qr_code' => '00020126'.fake()->numerify('################'),
            'ticket_url' => 'https://www.mercadopago.com.br/payments/'.fake()->numerify('##########').'/ticket',
            'expires_at' => Carbon::now()->addDay(),
            'paid_at' => null,
        ];
    }

    /**
     * Indicate that the charge was paid.
     */
    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ActivationChargeStatus::Paid,
            'paid_at' => Carbon::now(),
        ]);
    }

    /**
     * Indicate that the PIX of the charge expired without being paid.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ActivationChargeStatus::Expired,
            'expires_at' => Carbon::now()->subMinute(),
        ]);
    }

    /**
     * Indicate that the charge was cancelled.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ActivationChargeStatus::Cancelled,
        ]);
    }
}
