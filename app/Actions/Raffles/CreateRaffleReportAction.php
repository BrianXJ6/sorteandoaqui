<?php

namespace App\Actions\Raffles;

use App\DTOs\Raffles\RaffleReportDto;
use App\Exceptions\Raffles\RaffleNotReportable;
use App\Models\Raffle;
use App\Models\RaffleReport;
use App\Notifications\Raffles\RaffleWasReported;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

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

        return DB::transaction(function () use ($raffle, $dto): RaffleReport {
            Raffle::query()->whereKey($raffle->id)->lockForUpdate()->firstOrFail();

            $report = new RaffleReport();
            $report->forceFill([
                'raffle_id' => $raffle->id,
                'reason' => $dto->reason,
                'message' => trim($dto->message),
                'reporter_email' => $dto->reporterEmail === null || trim($dto->reporterEmail) === '' ? null : mb_strtolower(trim($dto->reporterEmail)),
            ])->save();

            $this->tellTheOrganizer($raffle, $report);

            return $report;
        });
    }

    /**
     * Tell the people of the company that the raffle was reported, with the reason only, and at most once a day for each raffle, so many reports do
     * not turn into many e-mails. The moment is written on the report that carried the notice, which is how the next ones know. A company that cannot
     * operate is not told, since nobody there can act on it.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\Models\RaffleReport $report
     *
     * @return void
     */
    private function tellTheOrganizer(Raffle $raffle, RaffleReport $report): void
    {
        $alreadyTold = RaffleReport::query()
            ->where('raffle_id', $raffle->id)
            ->where('organizer_notified_at', '>', Carbon::now()->subDay())
            ->exists();

        $company = $raffle->loadMissing('company')->company;

        if ($alreadyTold || ! $company->canOperate()) {
            return;
        }

        $report->forceFill(['organizer_notified_at' => Carbon::now()])->save();

        Notification::send($company->members()->get(), new RaffleWasReported($raffle, $report->reason->label()));
    }
}
