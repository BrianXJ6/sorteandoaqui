<?php

namespace App\Actions\Raffles;

use App\DTOs\Raffles\RaffleResultDto;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Raffles\RaffleResultAlreadyRegistered;
use App\Exceptions\Raffles\WinningNumberNotPaid;
use App\Exceptions\Raffles\WinningNumberNotSold;
use App\Exceptions\Tickets\NumberOutOfRange;
use App\Exceptions\Tickets\RaffleNotOnSale;
use App\Models\Raffle;
use App\Models\Ticket;
use App\Notifications\Raffles\RaffleWon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class RegisterRaffleResultAction
{
    /**
     * Register the result that the organizer declares and close the raffle. The draw is always external, so the
     * platform never chooses the winner: it only checks that the number exists, was sold and was paid, and the
     * organizer applies by themselves any rule for a number that was not sold. The result is registered only
     * once and cannot be changed, and closing the raffle releases the reservations that were not paid yet, while
     * the purchases under review stay for the organizer to answer. The buyer who holds the number is told by e-mail,
     * in the queue. The raffle row is locked so two results cannot be registered at the same time.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Raffles\RaffleResultDto $dto
     *
     * @return \App\Models\Raffle
     *
     * @throws \App\Exceptions\Raffles\RaffleResultAlreadyRegistered
     * @throws \App\Exceptions\Tickets\RaffleNotOnSale
     * @throws \App\Exceptions\Tickets\NumberOutOfRange
     * @throws \App\Exceptions\Raffles\WinningNumberNotSold
     * @throws \App\Exceptions\Raffles\WinningNumberNotPaid
     */
    public function handle(Raffle $raffle, RaffleResultDto $dto): Raffle
    {
        return DB::transaction(function () use ($raffle, $dto): Raffle {
            $raffle = $raffle->reloadLocked();

            if ($raffle->isClosed()) {
                throw new RaffleResultAlreadyRegistered();
            }

            if ($raffle->status !== RaffleStatus::Active) {
                throw new RaffleNotOnSale();
            }

            $ticket = $this->ticketOfTheWinningNumber($raffle, $dto->winningNumber);

            $this->releaseTheReservationsThatWereNotPaid($raffle);

            $raffle->forceFill([
                'status' => RaffleStatus::Closed,
                'winning_number' => $dto->winningNumber,
                'winner_purchase_id' => $ticket->purchase_id,
                'drawn_at' => Carbon::now(),
                'draw_note' => $dto->drawNote === null || trim($dto->drawNote) === '' ? null : trim($dto->drawNote),
            ])->save();

            Notification::route('mail', [$ticket->purchase->buyer_email => $ticket->purchase->buyer_name])
                ->notify(new RaffleWon($ticket->purchase));

            return $raffle;
        });
    }

    /**
     * Find the number that was drawn among the numbers that were sold, saying why it cannot win when it is not one
     * of them: it does not exist, nobody holds it, or the purchase that holds it was not paid yet.
     *
     * @param \App\Models\Raffle $raffle
     * @param int $winningNumber
     *
     * @return \App\Models\Ticket
     */
    private function ticketOfTheWinningNumber(Raffle $raffle, int $winningNumber): Ticket
    {
        if ($winningNumber < Raffle::FIRST_NUMBER || $winningNumber > $raffle->lastNumber()) {
            throw new NumberOutOfRange(
                (string) $winningNumber,
                $raffle->formatNumber(Raffle::FIRST_NUMBER),
                $raffle->formatNumber($raffle->lastNumber()),
                'winning_number',
            );
        }

        $ticket = $raffle->tickets()->where('number', $winningNumber)->with('purchase')->first()
            ?? throw new WinningNumberNotSold($raffle->formatNumber($winningNumber));

        if ($ticket->purchase->status !== PurchaseStatus::Paid) {
            throw new WinningNumberNotPaid($raffle->formatNumber($winningNumber));
        }

        return $ticket;
    }

    /**
     * Give back the numbers of the reservations that nobody said were paid and mark them as released, since a closed
     * raffle sells nothing more. It does not warn the buyers, as the manual release does not.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return void
     */
    private function releaseTheReservationsThatWereNotPaid(Raffle $raffle): void
    {
        $reserved = $raffle->purchases()->where('status', PurchaseStatus::Reserved)->pluck('id');

        Ticket::query()->whereIn('purchase_id', $reserved)->delete();

        $raffle->purchases()->whereIn('id', $reserved)->update([
            'status' => PurchaseStatus::Released,
            'expires_at' => null,
        ]);
    }
}
