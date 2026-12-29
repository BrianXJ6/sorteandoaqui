<?php

namespace Database\Factories;

use App\Enums\Raffles\ReportReason;
use App\Enums\Raffles\ReportStatus;
use App\Models\Raffle;
use App\Models\RaffleReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<RaffleReport>
 */
class RaffleReportFactory extends Factory
{
    /**
     * Define the model's default state: an open report.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'raffle_id' => Raffle::factory()->active(),
            'reason' => ReportReason::SuspectedScam,
            'message' => fake()->sentence(8),
            'reporter_email' => null,
            'status' => ReportStatus::Open,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_note' => null,
            'organizer_notified_at' => null,
        ];
    }

    /**
     * Indicate that the Support filed the report away.
     */
    public function dismissed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReportStatus::Dismissed,
            'reviewed_by' => User::factory(),
            'reviewed_at' => Carbon::now(),
            'review_note' => 'Sem procedência.',
        ]);
    }

    /**
     * Indicate that the Support escalated the report to the Admin.
     */
    public function escalated(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReportStatus::Escalated,
            'reviewed_by' => User::factory(),
            'reviewed_at' => Carbon::now(),
            'review_note' => 'Indícios de golpe.',
        ]);
    }
}
