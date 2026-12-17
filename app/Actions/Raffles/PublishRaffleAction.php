<?php

namespace App\Actions\Raffles;

use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Exceptions\Raffles\ActivationFeeRequired;
use App\Exceptions\Raffles\FreeRaffleAlreadyActive;
use App\Exceptions\Raffles\FreeRaffleMonthlyLimitReached;
use App\Exceptions\Raffles\MinimumProfileIncomplete;
use App\Exceptions\Raffles\RaffleAlreadyPublished;
use App\Exceptions\Raffles\RaffleIncomplete;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PublishRaffleAction
{
    /**
     * Publish a Free raffle, which locks its price, quantity, modality and prize. It needs the numbers
     * to be set and the company to have the minimum profile, and the money goes to the default receiving
     * account when the draft has none. A raffle that needs the activation fee cannot be published yet.
     * A company can publish three Free raffles per calendar month and have one of them published at a
     * time. The monthly limit is checked first because closing the raffle that is published would not
     * help once it is reached. The company row is locked so two drafts cannot be published together
     * past these limits.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return \App\Models\Raffle
     *
     * @throws \App\Exceptions\Raffles\RaffleAlreadyPublished
     * @throws \App\Exceptions\Raffles\RaffleIncomplete
     * @throws \App\Exceptions\Raffles\MinimumProfileIncomplete
     * @throws \App\Exceptions\Raffles\ActivationFeeRequired
     * @throws \App\Exceptions\Raffles\FreeRaffleMonthlyLimitReached
     * @throws \App\Exceptions\Raffles\FreeRaffleAlreadyActive
     */
    public function handle(Raffle $raffle): Raffle
    {
        return DB::transaction(function () use ($raffle): Raffle {
            $company = Company::query()->whereKey($raffle->company_id)->lockForUpdate()->firstOrFail();
            $raffle = $raffle->reloadLocked();

            if (! $raffle->isDraft()) {
                throw new RaffleAlreadyPublished();
            }

            if ($raffle->tier === null) {
                throw new RaffleIncomplete();
            }

            if (! $company->hasMinimumProfile()) {
                throw new MinimumProfileIncomplete();
            }

            if ($raffle->tier !== RaffleTier::Free) {
                throw new ActivationFeeRequired();
            }

            if ($this->freeRafflesPublishedThisMonth($company) >= RaffleTier::FREE_MAX_PER_MONTH) {
                throw new FreeRaffleMonthlyLimitReached();
            }

            if ($this->activeFreeRaffles($company) >= RaffleTier::FREE_MAX_ACTIVE) {
                throw new FreeRaffleAlreadyActive();
            }

            $raffle->forceFill([
                'status' => RaffleStatus::Active,
                'published_at' => Carbon::now(),
                'receiving_account_id' => $raffle->receiving_account_id
                    ?? $company->receivingAccounts()->where('is_default', true)->value('id'),
            ])->save();

            return $raffle;
        });
    }

    /**
     * Count the Free raffles that the company published in the current calendar month, which starts
     * and ends at midnight of the application timezone.
     *
     * @param \App\Models\Company $company
     *
     * @return int
     */
    private function freeRafflesPublishedThisMonth(Company $company): int
    {
        return $company->raffles()
            ->where('tier', RaffleTier::Free)
            ->whereBetween('published_at', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()])
            ->count();
    }

    /**
     * Count the Free raffles of the company that are published right now.
     *
     * @param \App\Models\Company $company
     *
     * @return int
     */
    private function activeFreeRaffles(Company $company): int
    {
        return $company->raffles()
            ->where('tier', RaffleTier::Free)
            ->where('status', RaffleStatus::Active)
            ->count();
    }
}
