<?php

namespace App\Actions\Raffles;

use App\DTOs\Raffles\RaffleCorrectionDto;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Exceptions\Raffles\CorrectionChangesStructure;
use App\Exceptions\Raffles\CorrectionReasonRequired;
use App\Exceptions\Raffles\RaffleNotCorrectable;
use App\Exceptions\Raffles\TotalNumbersBelowUsed;
use App\Models\Raffle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use OwenIt\Auditing\Events\AuditCustom;

class CorrectPublishedRaffleAction
{
    /**
     * Correct the fields that a raffle locks when it is published, the name of the prize, the quantity of numbers and the
     * price of a number, which only the support can do. It needs a reason, only a raffle that is on sale can be corrected,
     * and the correction cannot move the raffle to another tier or make its modality impossible, since that would let the
     * activation fee be dodged, nor lower the quantity below the numbers that are already reserved or sold. Past purchases
     * keep the amount that they were made for. The link of the raffle does not change. Every correction is audited with who
     * made it, what the values were, what they became and the reason, and asking for the values that the raffle already has
     * changes and records nothing.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Raffles\RaffleCorrectionDto $dto
     *
     * @return \App\Models\Raffle
     *
     * @throws \App\Exceptions\Raffles\CorrectionReasonRequired
     * @throws \App\Exceptions\Raffles\RaffleNotCorrectable
     * @throws \App\Exceptions\Raffles\CorrectionChangesStructure
     * @throws \App\Exceptions\Raffles\TotalNumbersBelowUsed
     */
    public function handle(Raffle $raffle, RaffleCorrectionDto $dto): Raffle
    {
        $reason = trim($dto->reason);

        if ($reason === '') {
            throw new CorrectionReasonRequired();
        }

        return DB::transaction(function () use ($raffle, $dto, $reason): Raffle {
            $raffle = $raffle->reloadLocked();

            if ($raffle->status !== RaffleStatus::Active) {
                throw new RaffleNotCorrectable();
            }

            $before = $raffle->only(['prize_name', 'total_numbers', 'number_price_cents']);
            $after = [
                'prize_name' => trim($dto->prizeName),
                'total_numbers' => $dto->totalNumbers,
                'number_price_cents' => $dto->numberPriceCents,
            ];

            if ($before === $after) {
                return $raffle;
            }

            $this->ensureTheStructureStays($raffle, $dto);
            $this->ensureTheNumbersInUseFit($raffle, $dto->totalNumbers);

            $raffle->forceFill([
                ...$after,
                'max_simultaneous_reservations' => min($raffle->max_simultaneous_reservations, $dto->totalNumbers),
            ])->save();

            $this->audit($raffle, $before, [...$after, 'reason' => $reason]);

            return $raffle;
        });
    }

    /**
     * Refuse a correction that moves the raffle to another tier, or leaves its modality without a place in the new
     * quantity, because those are decided before the activation fee is paid.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\DTOs\Raffles\RaffleCorrectionDto $dto
     *
     * @return void
     *
     * @throws \App\Exceptions\Raffles\CorrectionChangesStructure
     */
    private function ensureTheStructureStays(Raffle $raffle, RaffleCorrectionDto $dto): void
    {
        $tier = RaffleTier::classify($dto->totalNumbers, $dto->numberPriceCents);

        if ($tier !== $raffle->tier || ! in_array($raffle->modality, RaffleModality::allowedFor($dto->totalNumbers, $tier), true)) {
            throw new CorrectionChangesStructure();
        }
    }

    /**
     * Refuse a quantity that is lower than what is already in use: the highest number that has a ticket, counting from zero,
     * and the quantity that is sold or reserved, which in a raffle of quotas has no ticket yet.
     *
     * @param \App\Models\Raffle $raffle
     * @param int $totalNumbers
     *
     * @return void
     *
     * @throws \App\Exceptions\Raffles\TotalNumbersBelowUsed
     */
    private function ensureTheNumbersInUseFit(Raffle $raffle, int $totalNumbers): void
    {
        $highestNumber = $raffle->tickets()->max('number');
        $availability = $raffle->availability();
        $minimum = max($highestNumber === null ? 0 : (int) $highestNumber + 1, $availability['sold'] + $availability['held']);

        if ($totalNumbers < $minimum) {
            throw new TotalNumbersBelowUsed($minimum);
        }
    }

    /**
     * Record the correction in the audit trail as an event of its own, with the values before and after and the reason, so
     * it can be told apart from the edits of a draft, which are not audited.
     *
     * @param \App\Models\Raffle $raffle
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return void
     */
    private function audit(Raffle $raffle, array $before, array $after): void
    {
        $raffle->auditEvent = 'support_correction';
        $raffle->isCustomEvent = true;
        $raffle->auditCustomOld = $before;
        $raffle->auditCustomNew = $after;

        Event::dispatch(new AuditCustom($raffle));

        $raffle->isCustomEvent = false;
        $raffle->auditCustomOld = $raffle->auditCustomNew = null;
    }
}
