<?php

namespace App\DTOs\Raffles;

use App\Enums\Raffles\ReportStatus;
use Spatie\LaravelData\Data;

class ReportReviewDto extends Data
{
    /**
     * Create the DTO of the analysis of a report.
     *
     * @param \App\Enums\Raffles\ReportStatus $decision Dismissed to file the report away or Escalated to send it to the Admin
     * @param string $note why, which the Admin reads
     *
     * @return void
     */
    public function __construct(
        public readonly ReportStatus $decision,
        public readonly string $note,
    ) {
    }
}
