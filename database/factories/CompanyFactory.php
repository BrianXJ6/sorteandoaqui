<?php

namespace Database\Factories;

use App\Enums\Companies\CompanyStatus;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(),
        ];
    }

    /**
     * Indicate that the administration suspended the account, with the reason that the organizer reads.
     */
    public function suspended(string $reason = 'Em análise pelo atendimento.'): static
    {
        return $this->state(fn (array $attributes) => ['status' => CompanyStatus::Suspended, 'status_reason' => $reason]);
    }

    /**
     * Indicate that the administration blocked the account, with the reason that the organizer reads.
     */
    public function blocked(string $reason = 'Conta bloqueada pela administração.'): static
    {
        return $this->state(fn (array $attributes) => ['status' => CompanyStatus::Blocked, 'status_reason' => $reason]);
    }
}
