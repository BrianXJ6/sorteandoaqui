<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\CompanyInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @extends Factory<CompanyInvitation>
 */
class CompanyInvitationFactory extends Factory
{
    /**
     * Define the model's default state: a pending invitation. The token is Str::random, and a test that needs to open it passes its own
     * `token_hash` made with CompanyInvitation::hashOf.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'email' => fake()->unique()->safeEmail(),
            'token_hash' => CompanyInvitation::hashOf(Str::random(40)),
            'invited_by' => null,
            'expires_at' => Carbon::now()->addDays(CompanyInvitation::VALIDITY_DAYS),
            'accepted_at' => null,
        ];
    }

    /**
     * Indicate that the invitation was opened with the given token.
     */
    public function withToken(string $token): static
    {
        return $this->state(fn (array $attributes) => ['token_hash' => CompanyInvitation::hashOf($token)]);
    }

    /**
     * Indicate that the invitation expired.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => ['expires_at' => Carbon::now()->subMinute()]);
    }

    /**
     * Indicate that the invitation was accepted.
     */
    public function accepted(): static
    {
        return $this->state(fn (array $attributes) => ['accepted_at' => Carbon::now()]);
    }
}
