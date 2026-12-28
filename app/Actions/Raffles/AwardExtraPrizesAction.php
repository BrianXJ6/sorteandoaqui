<?php

namespace App\Actions\Raffles;

use App\Enums\Raffles\RafflePrizeKind;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\RafflePrize;
use App\Models\Ticket;
use App\Notifications\Raffles\ExtraPrizesWon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class AwardExtraPrizesAction
{
    /**
     * Find who won the extra prizes of a raffle that is closing and write it down, so the result never changes afterwards, and
     * tell each winner by e-mail, once per person with all of their prizes. It runs inside the transaction that closes the
     * raffle, after the reservations that were not paid were released, so only paid numbers count.
     *
     * A bonus number belongs to whoever holds that number in a paid purchase, and stays without a winner when it was not
     * sold. The ranking rewards who bought the most paid numbers, counting all the purchases made with the same e-mail,
     * and a tie goes to the person who paid first. Each place goes to a different person, and a place that has nobody left
     * stays without a winner. The same person can win bonus numbers and a place of the ranking.
     *
     * @param \App\Models\Raffle $raffle the raffle that is being closed
     *
     * @return void
     */
    public function handle(Raffle $raffle): void
    {
        $prizes = $raffle->extraPrizes()->orderBy('id')->get();

        if ($prizes->isEmpty()) {
            return;
        }

        $holders = $this->holdersOfTheBonusNumbers($raffle, $prizes);
        $standings = $this->standings($raffle);

        $won = collect();

        foreach ($prizes as $prize) {
            $winner = $prize->kind === RafflePrizeKind::BonusNumber
                ? $holders->get($prize->number)
                : $standings->get((int) $prize->position - 1);

            if ($winner === null) {
                continue;
            }

            $prize->forceFill(['winner_purchase_id' => $winner->id])->save();
            $won->push([$winner, $prize->name]);
        }

        $this->notify($won);
    }

    /**
     * Get the purchase that holds each bonus number that was sold and paid, by number.
     *
     * @param \App\Models\Raffle $raffle
     * @param \Illuminate\Support\Collection<int, \App\Models\RafflePrize> $prizes
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Purchase>
     */
    private function holdersOfTheBonusNumbers(Raffle $raffle, Collection $prizes): Collection
    {
        $numbers = $prizes->where('kind', RafflePrizeKind::BonusNumber)->pluck('number')->all();

        return $raffle->tickets()
            ->whereIn('number', $numbers)
            ->whereHas('purchase', fn ($query) => $query->where('status', PurchaseStatus::Paid))
            ->with('purchase')
            ->get()
            ->mapWithKeys(fn (Ticket $ticket): array => [$ticket->number => $ticket->purchase]);
    }

    /**
     * Get the people who bought the most paid numbers, best first, up to the places the ranking has. A person is the
     * e-mail, without caring about capital letters, and is represented by their oldest paid purchase, which also decides
     * a tie.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Purchase>
     */
    private function standings(Raffle $raffle): Collection
    {
        $rows = DB::table('tickets')
            ->join('purchases', 'purchases.id', '=', 'tickets.purchase_id')
            ->where('tickets.raffle_id', $raffle->id)
            ->where('purchases.status', PurchaseStatus::Paid->value)
            ->groupBy(DB::raw('lower(purchases.buyer_email)'))
            ->orderByDesc(DB::raw('count(tickets.id)'))
            ->orderBy(DB::raw('min(purchases.id)'))
            ->limit(RafflePrize::MAX_RANKING_PLACES)
            ->select(DB::raw('min(purchases.id) as purchase_id'))
            ->pluck('purchase_id');

        $purchases = Purchase::query()->whereIn('id', $rows)->get()->keyBy('id');

        return $rows->map(fn (int|string $id): Purchase => $purchases[(int) $id])->values();
    }

    /**
     * Tell each winner, once, which extra prizes they won.
     *
     * @param \Illuminate\Support\Collection<int, array{0: \App\Models\Purchase, 1: string}> $won
     *
     * @return void
     */
    private function notify(Collection $won): void
    {
        $won->groupBy(fn (array $entry): string => mb_strtolower($entry[0]->buyer_email))
            ->each(function (Collection $entries): void {
                /** @var \App\Models\Purchase $purchase */
                $purchase = $entries->first()[0];

                Notification::route('mail', [$purchase->buyer_email => $purchase->buyer_name])
                    ->notify(new ExtraPrizesWon($purchase, $entries->pluck(1)->all()));
            });
    }
}
