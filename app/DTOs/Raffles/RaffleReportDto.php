<?php

namespace App\DTOs\Raffles;

use App\Enums\Raffles\ReportReason;
use Spatie\LaravelData\Data;

class RaffleReportDto extends Data
{
    /**
     * Create the DTO of a report of a raffle.
     *
     * @param \App\Enums\Raffles\ReportReason $reason
     * @param string $message
     * @param string|null $reporterEmail where the visitor can be reached, when they want to
     *
     * @return void
     */
    public function __construct(
        public readonly ReportReason $reason,
        public readonly string $message,
        public readonly ?string $reporterEmail = null,
    ) {
    }
}
