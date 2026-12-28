<?php

namespace App\Actions\Raffles;

use App\Enums\Payments\ActivationChargeStatus;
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
     * Create the action.
     *
     * @param \App\Actions\Raffles\ActivateRaffleAction $activateRaffle
     *
     * @return void
     */
    public function __construct(private readonly ActivateRaffleAction $activateRaffle)
    {
    }

    /**
     * Publish a raffle, which locks its price, quantity, modality and prize. It needs the numbers
     * to be set and the company to have the minimum profile, and the money goes to the default receiving
     * account when the draft has none. A raffle that needs the activation fee is published only after a charge
     * that covers the fee was paid, and then it skips the limits of the Free tier, which are only about Free raffles.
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
                if (! $this->activationFeeIsPaid($raffle)) {
                    throw new ActivationFeeRequired();
                }

                return $this->activateRaffle->handle($raffle);
            }

            if ($this->freeRafflesPublishedThisMonth($company) >= RaffleTier::FREE_MAX_PER_MONTH) {
                throw new FreeRaffleMonthlyLimitReached();
            }

            if ($this->activeFreeRaffles($company) >= RaffleTier::FREE_MAX_ACTIVE) {
                throw new FreeRaffleAlreadyActive();
            }

            return $this->activateRaffle->handle($raffle);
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
    /**
     * Determine whether a charge of the activation fee was paid for an amount that covers the fee of the raffle as it
     * is now. A payment that was made for less, because the numbers or the price changed afterwards, does not count.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return bool
     */
    private function activationFeeIsPaid(Raffle $raffle): bool
    {
        return $raffle->activationCharges()
            ->where('status', ActivationChargeStatus::Paid)
            ->where('amount_cents', '>=', (int) $raffle->activationFeeCents())
            ->exists();
    }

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
