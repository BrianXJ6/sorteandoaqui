<?php

namespace Database\Factories;

use App\Enums\Payments\PixKeyType;
use App\Enums\Payments\ReceivingAccountType;
use App\Models\Company;
use App\Models\ReceivingAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ReceivingAccount>
 */
class ReceivingAccountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'type' => ReceivingAccountType::PixManual,
            'name' => 'Conta '.fake()->word(),
            'pix_key_type' => PixKeyType::Random,
            'pix_key' => fake()->uuid(),
            'holder_name' => Str::limit(fake()->name(), 25, ''),
            'city' => Str::limit(fake()->city(), 15, ''),
            'is_default' => false,
        ];
    }

    /**
     * Indicate that the account is the default one of its company.
     */
    public function default(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_default' => true,
        ]);
    }
}
