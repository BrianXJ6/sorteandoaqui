<?php

namespace App\Actions\Raffles;

use App\DTOs\Raffles\RaffleReportDto;
use App\Exceptions\Raffles\RaffleNotReportable;
use App\Models\Raffle;
use App\Models\RaffleReport;

class CreateRaffleReportAction
{
    /**
     * Record a report that a visitor made about a raffle. Anyone can report, with no account, but only a raffle that the public can see
     * has a page to report from, so a draft is refused. The report starts open, for the Support to analyze.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Raffles\RaffleReportDto $dto
     *
     * @return \App\Models\RaffleReport
     *
     * @throws \App\Exceptions\Raffles\RaffleNotReportable
     */
    public function handle(Raffle $raffle, RaffleReportDto $dto): RaffleReport
    {
        if (! $raffle->isPublic()) {
            throw new RaffleNotReportable();
        }

        $report = new RaffleReport();
        $report->forceFill([
            'raffle_id' => $raffle->id,
            'reason' => $dto->reason,
            'message' => trim($dto->message),
            'reporter_email' => $dto->reporterEmail === null || trim($dto->reporterEmail) === '' ? null : mb_strtolower(trim($dto->reporterEmail)),
        ])->save();

        return $report;
    }
}
