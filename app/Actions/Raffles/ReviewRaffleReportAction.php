<?php

namespace App\Actions\Raffles;

use App\DTOs\Raffles\ReportReviewDto;
use App\Enums\Raffles\ReportStatus;
use App\Exceptions\Raffles\ReportAlreadyReviewed;
use App\Models\Raffle;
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
     * required, since the Admin reads it. A report is analyzed once, and two people doing it together cannot both win. When asked, the same
     * decision and reason go to every other report still open about the same raffle, which is how many reports of one problem are closed at once.
     * Each reporter who left an e-mail is told once, even if they reported twice.
     *
     * @param \App\Models\RaffleReport $report
     * @param \App\Models\User $reviewer
     * @param \App\DTOs\Raffles\ReportReviewDto $dto
     * @param bool $everyOpenOfTheRaffle whether the decision also closes the other open reports of the same raffle
     *
     * @return \App\Models\RaffleReport
     *
     * @throws \App\Exceptions\Raffles\ReportAlreadyReviewed
     * @throws \InvalidArgumentException when the decision is not one of the two that exist
     */
    public function handle(RaffleReport $report, User $reviewer, ReportReviewDto $dto, bool $everyOpenOfTheRaffle = false): RaffleReport
    {
        if (! in_array($dto->decision, [ReportStatus::Dismissed, ReportStatus::Escalated], true)) {
            throw new InvalidArgumentException('A report is either dismissed or escalated.');
        }

        return DB::transaction(function () use ($report, $reviewer, $dto, $everyOpenOfTheRaffle): RaffleReport {
            $report = $report->reloadLocked();

            if ($report->status !== ReportStatus::Open) {
                throw new ReportAlreadyReviewed();
            }

            $raffle = $report->raffle()->firstOrFail();
            $told = [];
            $this->close($report, $raffle, $reviewer, $dto, $told);

            if ($everyOpenOfTheRaffle) {
                RaffleReport::query()
                    ->where('raffle_id', $report->raffle_id)
                    ->where('status', ReportStatus::Open)
                    ->whereKeyNot($report->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->each(fn (RaffleReport $other) => $this->close($other, $raffle, $reviewer, $dto, $told));
            }

            return $report;
        });
    }

    /**
     * Close one report with the decision and tell its reporter, unless that e-mail was already told in this analysis.
     *
     * @param \App\Models\RaffleReport $report
     * @param \App\Models\Raffle $raffle the raffle of the report, loaded once for all the reports that are closed together
     * @param \App\Models\User $reviewer
     * @param \App\DTOs\Raffles\ReportReviewDto $dto
     * @param array<string, true> $told the e-mails already told, by reference
     *
     * @return void
     */
    private function close(RaffleReport $report, Raffle $raffle, User $reviewer, ReportReviewDto $dto, array &$told): void
    {
        $report->forceFill([
            'status' => $dto->decision,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => Carbon::now(),
            'review_note' => trim($dto->note),
        ])->save();

        if ($report->reporter_email === null || isset($told[$report->reporter_email])) {
            return;
        }

        $told[$report->reporter_email] = true;

        Notification::route('mail', $report->reporter_email)->notify(new ReportOutcome($raffle, $dto->decision));
    }
}
