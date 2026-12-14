<?php

namespace Database\Factories;

use App\Enums\Companies\CompanyRole;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyMember>
 */
class CompanyMemberFactory extends Factory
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
            'user_id' => User::factory(),
            'role' => CompanyRole::Collaborator,
        ];
    }

    /**
     * Indicate that the member owns the company.
     */
    public function owner(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => CompanyRole::Owner,
        ]);
    }
}
