<?php

namespace App\Actions\Tickets;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Tickets\PaymentsAwaitingReview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class SendPaymentReviewRemindersAction
{
    /**
     * How long a payment waits, after the buyer reported it, before the organizer is reminded for the first time.
     */
    public const FIRST_REMINDER_AFTER_HOURS = 24;

    /**
     * How long to wait before reminding again, for as long as there are payments to check.
     */
    public const REMINDER_EVERY_HOURS = 72;

    /**
     * Remind the organizers of the payments that buyers reported and nobody checked. A company is due when it has
     * a payment that was reported more than 24 hours ago and was not part of a reminder in the last 72 hours, and
     * then it gets a single e-mail, sent to everyone who follows its sales, with every payment waiting in each of
     * its raffles. All of them count as reminded, so the same company is not reminded again for 72 hours even if
     * other buyers report meanwhile. It returns how many companies were reminded.
     *
     * @return int
     */
    public function handle(): int
    {
        $dueCompanies = Company::query()
            ->whereIn('id', $this->dueCompanyIds())
            ->where('status', CompanyStatus::Active)
            ->get();

        return $dueCompanies->filter(fn (Company $company): bool => $this->remind($company))->count();
    }

    /**
     * Find the companies that have a payment waiting for long enough and not reminded recently.
     *
     * @return Builder<Raffle>
     */
    private function dueCompanyIds(): Builder
    {
        return Raffle::query()
            ->select('company_id')
            ->whereIn('id', $this->duePurchases()->select('raffle_id'));
    }

    /**
     * Get the purchases under review that make a company due for a reminder.
     *
     * @return Builder<Purchase>
     */
    private function duePurchases(): Builder
    {
        $now = Carbon::now();

        return Purchase::query()
            ->where('status', PurchaseStatus::UnderReview)
            ->where('reported_at', '<=', $now->copy()->subHours(self::FIRST_REMINDER_AFTER_HOURS))
            ->where(fn ($query) => $query
                ->whereNull('last_reminder_at')
                ->orWhere('last_reminder_at', '<=', $now->copy()->subHours(self::REMINDER_EVERY_HOURS)));
    }

    /**
     * Send the reminder of a company and mark what it listed as reminded, in one transaction that locks the
     * company, checking again that it is still due. It says whether the reminder was sent.
     *
     * @param \App\Models\Company $company
     *
     * @return bool
     */
    private function remind(Company $company): bool
    {
        return DB::transaction(function () use ($company): bool {
            $locked = $company->reloadLocked();

            if (! $locked->canOperate()) {
                return false;
            }

            $stillDue = $this->duePurchases()
                ->whereIn('raffle_id', $company->raffles()->select('id'))
                ->exists();

            if (! $stillDue) {
                return false;
            }

            $pending = Purchase::query()
                ->where('status', PurchaseStatus::UnderReview)
                ->whereIn('raffle_id', $company->raffles()->select('id'))
                ->with('raffle')
                ->get();

            $raffles = $pending->groupBy('raffle_id')
                ->map(fn ($purchases): array => [
                    'prize_name' => $purchases->first()->raffle->prize_name,
                    'count' => $purchases->count(),
                    'url' => route('company.raffles.sales', [$company, $purchases->first()->raffle, 'status' => 'under_review']),
                ])
                ->values()
                ->all();

            Notification::send($company->members, new PaymentsAwaitingReview($raffles));

            Purchase::query()->whereIn('id', $pending->modelKeys())->update(['last_reminder_at' => Carbon::now()]);

            return true;
        });
    }
}
