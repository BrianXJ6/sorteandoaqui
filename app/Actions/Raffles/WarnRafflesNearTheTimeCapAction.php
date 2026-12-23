<?php

namespace App\Actions\Raffles;

use App\Enums\Raffles\RaffleStatus;
use App\Models\Raffle;
use App\Notifications\Raffles\RaffleNearTheTimeCap;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class WarnRafflesNearTheTimeCapAction
{
    /**
     * Warn the people who follow a raffle that it is about to reach the time limit, once, during the last thirty days. Only a raffle
     * that is on sale is warned, one that is already past the limit is left for the cancellation, and an account that cannot operate is
     * not warned, since nobody there can act on it. Each raffle is checked again with its row locked, so two runs at the same time do not
     * warn twice. It returns how many raffles were warned.
     *
     * @return int
     */
    public function handle(): int
    {
        $warned = 0;

        $this->candidates()->get()
            ->filter(fn (Raffle $raffle): bool => $this->isInTheWindow($raffle))
            ->each(function (Raffle $raffle) use (&$warned): void {
                if ($this->warn($raffle->id)) {
                    $warned++;
                }
            });

        return $warned;
    }

    /**
     * Find the raffles that may be inside the warning window and were not warned yet. The search takes three days more on each side than
     * the window, because six months after a day at the end of a month is not always the same distance in days, and the exact check is
     * made with the moment that the raffle says it reaches the limit, which is the one in the e-mail.
     *
     * @return Builder<Raffle>
     */
    private function candidates(): Builder
    {
        $now = Carbon::now();

        return Raffle::query()
            ->where('status', RaffleStatus::Active)
            ->whereNull('time_cap_warned_at')
            ->where('published_at', '>', $now->copy()->subMonthsNoOverflow(Raffle::TIME_CAP_MONTHS)->subDays(3))
            ->where('published_at', '<=', $now->copy()->addDays(Raffle::TIME_CAP_WARNING_DAYS)->subMonthsNoOverflow(Raffle::TIME_CAP_MONTHS)->addDays(3));
    }

    /**
     * Determine whether the raffle reaches the limit within the next thirty days and has not reached it yet.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return bool
     */
    private function isInTheWindow(Raffle $raffle): bool
    {
        $now = Carbon::now();
        $capAt = $raffle->timeCapAt();

        return $capAt !== null
            && $capAt->greaterThan($now)
            && $capAt->lessThanOrEqualTo($now->copy()->addDays(Raffle::TIME_CAP_WARNING_DAYS));
    }

    /**
     * Warn the members of the account of a raffle and record it, in one transaction that locks the raffle and checks again that it is
     * still due. It says whether the warning was sent.
     *
     * @param int $id
     *
     * @return bool
     */
    private function warn(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $raffle = $this->candidates()->whereKey($id)->lockForUpdate()->first();

            if ($raffle === null || ! $this->isInTheWindow($raffle)) {
                return false;
            }

            $raffle->loadMissing('company.members');

            if (! $raffle->company->canOperate()) {
                return false;
            }

            Notification::send($raffle->company->members, new RaffleNearTheTimeCap($raffle));

            $raffle->forceFill(['time_cap_warned_at' => Carbon::now()])->save();

            return true;
        });
    }
}
