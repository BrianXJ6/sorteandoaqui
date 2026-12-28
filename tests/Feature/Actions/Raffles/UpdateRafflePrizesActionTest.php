<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\UpdateRafflePrizesAction;
use App\DTOs\Raffles\RafflePrizesDto;
use App\Enums\Raffles\BonusReveal;
use App\Enums\Raffles\RafflePrizeKind;
use App\Enums\Raffles\RaffleTier;
use App\Exceptions\Raffles\DuplicateBonusNumber;
use App\Exceptions\Raffles\ExtraPrizesNotAllowed;
use App\Exceptions\Raffles\RaffleFieldsLocked;
use App\Exceptions\Raffles\RaffleNumbersNotSet;
use App\Exceptions\Raffles\TooManyExtraPrizes;
use App\Exceptions\Tickets\NumberOutOfRange;
use App\Models\Raffle;
use App\Models\RafflePrize;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateRafflePrizesActionTest extends TestCase
{
    use RefreshDatabase;

    public function testSavesTheBonusNumbersTheRankingAndTheRevealOfADraft(): void
    {
        $raffle = $this->basicDraft();

        $this->update($raffle, new RafflePrizesDto(
            BonusReveal::AtClose,
            [['number' => 7, 'name' => 'Vale-compras'], ['number' => 150, 'name' => 'Fone']],
            ['Churrasqueira', 'Cafeteira'],
        ));

        $prizes = $raffle->extraPrizes()->orderBy('id')->get();
        $this->assertCount(4, $prizes);
        $this->assertSame(RafflePrizeKind::BonusNumber, $prizes[0]->kind);
        $this->assertSame([7, 'Vale-compras', null], [$prizes[0]->number, $prizes[0]->name, $prizes[0]->position]);
        $this->assertSame([150, 'Fone'], [$prizes[1]->number, $prizes[1]->name]);
        $this->assertSame([RafflePrizeKind::BuyerRanking, 1, 'Churrasqueira', null], [$prizes[2]->kind, $prizes[2]->position, $prizes[2]->name, $prizes[2]->number]);
        $this->assertSame([2, 'Cafeteira'], [$prizes[3]->position, $prizes[3]->name]);
        $this->assertSame(BonusReveal::AtClose, $raffle->fresh()->bonus_reveal);
    }

    public function testReplacesWhatWasSavedBefore(): void
    {
        $raffle = $this->basicDraft();
        RafflePrize::factory()->for($raffle)->bonus(3)->create();
        RafflePrize::factory()->for($raffle)->ranking(1)->create();

        $this->update($raffle, new RafflePrizesDto(BonusReveal::Immediate, [['number' => 9, 'name' => 'Novo']], []));

        $this->assertSame([9], $raffle->extraPrizes()->pluck('number')->all());
    }

    public function testAnEmptyListClearsTheExtraPrizes(): void
    {
        $raffle = $this->basicDraft();
        RafflePrize::factory()->for($raffle)->bonus(3)->create();

        $this->update($raffle, new RafflePrizesDto(BonusReveal::Immediate, [], []));

        $this->assertSame(0, $raffle->extraPrizes()->count());
    }

    public function testTheFreeTierHasNoExtraPrizes(): void
    {
        $raffle = Raffle::factory()->create();

        $this->assertRefused(ExtraPrizesNotAllowed::class, $raffle, new RafflePrizesDto(BonusReveal::Immediate, [['number' => 1, 'name' => 'X']], []));
    }

    public function testNeedsTheNumbersFirst(): void
    {
        $raffle = Raffle::factory()->firstStepOnly()->create();

        $this->assertRefused(RaffleNumbersNotSet::class, $raffle, new RafflePrizesDto(BonusReveal::Immediate));
    }

    public function testThePrizesLockWhenTheRaffleIsPublished(): void
    {
        $raffle = Raffle::factory()->active()->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);

        $this->assertRefused(RaffleFieldsLocked::class, $raffle, new RafflePrizesDto(BonusReveal::Immediate, [['number' => 1, 'name' => 'X']], []));
    }

    public function testABonusNumberMustExistInTheRaffleFromTheFirstToTheLastNumber(): void
    {
        $raffle = $this->basicDraft();

        $this->update($raffle, new RafflePrizesDto(BonusReveal::Immediate, [['number' => 0, 'name' => 'Primeira'], ['number' => 199, 'name' => 'Última']], []));
        $this->assertSame([0, 199], $raffle->extraPrizes()->orderBy('number')->pluck('number')->all());

        $this->assertRefused(NumberOutOfRange::class, $raffle, new RafflePrizesDto(BonusReveal::Immediate, [['number' => 200, 'name' => 'Fora']], []));
    }

    public function testANumberCannotBeABonusNumberTwice(): void
    {
        $raffle = $this->basicDraft();

        $this->assertRefused(DuplicateBonusNumber::class, $raffle, new RafflePrizesDto(BonusReveal::Immediate, [['number' => 5, 'name' => 'A'], ['number' => 5, 'name' => 'B']], []));
    }

    public function testThereAreLimitsOnTheQuantityOfPrizes(): void
    {
        $raffle = $this->basicDraft();
        $bonus = fn (int $count): array => array_map(fn (int $n): array => ['number' => $n, 'name' => 'P'.$n], range(0, $count - 1));

        $this->update($raffle, new RafflePrizesDto(BonusReveal::Immediate, $bonus(20), ['A', 'B', 'C']));
        $this->assertSame(23, $raffle->extraPrizes()->count());

        $this->assertRefused(TooManyExtraPrizes::class, $raffle, new RafflePrizesDto(BonusReveal::Immediate, $bonus(21), []));
        $this->assertRefused(TooManyExtraPrizes::class, $raffle, new RafflePrizesDto(BonusReveal::Immediate, [], ['A', 'B', 'C', 'D']));
        $this->assertSame(23, $raffle->extraPrizes()->count());
    }

    public function testARefusalKeepsWhatWasSavedBefore(): void
    {
        $raffle = $this->basicDraft();
        RafflePrize::factory()->for($raffle)->bonus(3)->create();

        $this->assertRefused(DuplicateBonusNumber::class, $raffle, new RafflePrizesDto(BonusReveal::AtClose, [['number' => 5, 'name' => 'A'], ['number' => 5, 'name' => 'B']], []));

        $this->assertSame([3], $raffle->extraPrizes()->pluck('number')->all());
        $this->assertSame(BonusReveal::Immediate, $raffle->fresh()->bonus_reveal);
    }

    /**
     * Run the action under test.
     */
    private function update(Raffle $raffle, RafflePrizesDto $dto): Raffle
    {
        return app(UpdateRafflePrizesAction::class)->handle($raffle, $dto);
    }

    /**
     * Run the action and say it must be refused with the given exception.
     *
     * @param class-string<\Throwable> $exception
     */
    private function assertRefused(string $exception, Raffle $raffle, RafflePrizesDto $dto): void
    {
        try {
            $this->update($raffle, $dto);
            $this->fail('The prizes should have been refused.');
        } catch (\Throwable $thrown) {
            $this->assertInstanceOf($exception, $thrown);
        }
    }

    /**
     * Create a draft of the Basic tier with 200 numbers, from 0 to 199.
     */
    private function basicDraft(): Raffle
    {
        return Raffle::factory()->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);
    }
}
