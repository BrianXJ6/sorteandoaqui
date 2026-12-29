<?php

namespace App\Actions\Raffles;

use App\DTOs\Raffles\ReportReviewDto;
use App\Enums\Raffles\ReportStatus;
use App\Exceptions\Raffles\ReportAlreadyReviewed;
use App\Models\RaffleReport;
use App\Models\User;
use App\Notifications\Raffles\ReportOutcome;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

class ReviewRaffleReportAction
{
    /**
     * Record the analysis of a report: the Support either files it away, because it has no grounds, or escalates it to the Admin, who
     * decides about the account on the screen of the companies. Either way the person, the moment and the reason are kept, and the reason is
     * required, since the Admin reads it. A report is analyzed once, and two people doing it together cannot both win.
     *
     * @param \App\Models\RaffleReport $report
     * @param \App\Models\User $reviewer
     * @param \App\DTOs\Raffles\ReportReviewDto $dto
     *
     * @return \App\Models\RaffleReport
     *
     * @throws \App\Exceptions\Raffles\ReportAlreadyReviewed
     * @throws \InvalidArgumentException when the decision is not one of the two that exist
     */
    public function handle(RaffleReport $report, User $reviewer, ReportReviewDto $dto): RaffleReport
    {
        if (! in_array($dto->decision, [ReportStatus::Dismissed, ReportStatus::Escalated], true)) {
            throw new InvalidArgumentException('A report is either dismissed or escalated.');
        }

        return DB::transaction(function () use ($report, $reviewer, $dto): RaffleReport {
            $report = $report->reloadLocked();

            if ($report->status !== ReportStatus::Open) {
                throw new ReportAlreadyReviewed();
            }

            $report->forceFill([
                'status' => $dto->decision,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => Carbon::now(),
                'review_note' => trim($dto->note),
            ])->save();

            if ($report->reporter_email !== null) {
                Notification::route('mail', $report->reporter_email)->notify(new ReportOutcome($report->raffle()->firstOrFail(), $dto->decision));
            }

            return $report;
        });
    }
}
