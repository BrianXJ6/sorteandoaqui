<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\CorrectPublishedRaffleAction;
use App\DTOs\Raffles\RaffleCorrectionDto;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Raffles\CorrectionChangesStructure;
use App\Exceptions\Raffles\CorrectionReasonRequired;
use App\Exceptions\Raffles\RaffleNotCorrectable;
use App\Exceptions\Raffles\TotalNumbersBelowUsed;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CorrectPublishedRaffleActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function emptyReasons(): array
    {
        return [
            'empty' => [''],
            'only spaces' => ['   '],
            'only a line break' => ["\n"],
        ];
    }

    public function testCorrectsTheNameOfThePrizeOfARaffleThatIsOnSale(): void
    {
        $raffle = $this->freeRaffle(['prize_name' => 'Cesta de cafe', 'slug' => 'cesta-de-cafe-abc123']);

        $this->correct($raffle, prize: 'Cesta de café');

        $this->assertSame('Cesta de café', $raffle->fresh()->prize_name);
        $this->assertSame('cesta-de-cafe-abc123', $raffle->fresh()->slug);
    }

    public function testCorrectsThePriceAndTheQuantityWithinTheSameTier(): void
    {
        $raffle = $this->freeRaffle(['max_simultaneous_reservations' => 10]);

        $this->correct($raffle, total: 8, priceCents: 600);

        $fresh = $raffle->fresh();
        $this->assertSame(8, $fresh->total_numbers);
        $this->assertSame(600, $fresh->number_price_cents);
        $this->assertSame(8, $fresh->max_simultaneous_reservations);
        $this->assertSame(RaffleTier::Free, $fresh->tier);
    }

    public function testKeepsTheAmountOfThePurchasesThatWereAlreadyMade(): void
    {
        $raffle = $this->freeRaffle();
        $purchase = Purchase::factory()->paid()->for($raffle)->create(['quantity' => 2, 'amount_cents' => 1_000]);
        Ticket::factory()->for($purchase)->create(['number' => 1]);
        Ticket::factory()->for($purchase)->create(['number' => 2]);

        $this->correct($raffle, priceCents: 700);

        $this->assertSame(1_000, $purchase->fresh()->amount_cents);
    }

    public function testCorrectsARaffleOfQuotasOfTheBasicTier(): void
    {
        $raffle = $this->quotaRaffle();

        $this->correct($raffle, total: 300, priceCents: 250);

        $this->assertSame(300, $raffle->fresh()->total_numbers);
        $this->assertSame(RaffleTier::Basic, $raffle->fresh()->tier);
    }

    public function testRecordsInTheAuditTrailWhoCorrectedWhatItWasWhatItBecameAndWhy(): void
    {
        config(['audit.console' => true]);
        $support = User::factory()->internal(\App\Enums\Users\InternalRole::Support)->create();
        $raffle = $this->freeRaffle(['prize_name' => 'Cesta de cafe']);

        $this->actingAs($support);
        $this->correct($raffle, prize: 'Cesta de café', priceCents: 600, reason: 'O organizador errou o acento e o valor ao publicar.');

        $audit = Audit::query()->where('auditable_type', Raffle::class)->where('auditable_id', $raffle->id)->sole();
        $this->assertSame('support_correction', $audit->event);
        $this->assertSame($support->id, $audit->user_id);
        $this->assertSame(['prize_name' => 'Cesta de cafe', 'total_numbers' => 10, 'number_price_cents' => 500], $audit->old_values);
        $this->assertSame('Cesta de café', $audit->new_values['prize_name']);
        $this->assertSame(600, $audit->new_values['number_price_cents']);
        $this->assertSame('O organizador errou o acento e o valor ao publicar.', $audit->new_values['reason']);
    }

    #[DataProvider('emptyReasons')]
    public function testRefusesToCorrectWithoutAReasonAndChangesNothing(string $reason): void
    {
        config(['audit.console' => true]);
        $raffle = $this->freeRaffle(['prize_name' => 'Cesta de cafe']);

        try {
            $this->correct($raffle, prize: 'Cesta de café', reason: $reason);

            $this->fail('A correction without a reason was accepted.');
        } catch (CorrectionReasonRequired $exception) {
            $this->assertSame('reason', $exception->field());
        }

        $this->assertSame('Cesta de cafe', $raffle->fresh()->prize_name);
        $this->assertSame(0, Audit::query()->count());
    }

    public function testAskingForTheValuesThatTheRaffleAlreadyHasChangesAndRecordsNothing(): void
    {
        config(['audit.console' => true]);
        $raffle = $this->freeRaffle(['prize_name' => 'Cesta de café']);

        $this->correct($raffle);

        $this->assertSame(0, Audit::query()->count());
    }

    public function testRefusesADraftBecauseTheOrganizerStillEditsIt(): void
    {
        $draft = Raffle::factory()->create(['prize_name' => 'Cesta']);

        $this->expectException(RaffleNotCorrectable::class);

        $this->correct($draft, prize: 'Cesta nova');
    }

    public function testRefusesAClosedRaffleBecauseTheResultIsAlreadyDeclared(): void
    {
        $closed = Raffle::factory()->closed()->create(['prize_name' => 'Cesta']);

        try {
            $this->correct($closed, prize: 'Cesta nova');

            $this->fail('A closed raffle was corrected.');
        } catch (RaffleNotCorrectable $exception) {
            $this->assertSame('raffle', $exception->field());
        }

        $this->assertSame('Cesta', $closed->fresh()->prize_name);
    }

    public function testDecidesFromTheCurrentStateAndNotFromAStaleCopy(): void
    {
        $raffle = $this->freeRaffle();
        $stale = Raffle::query()->findOrFail($raffle->id);
        Raffle::query()->whereKey($raffle->id)->update(['status' => RaffleStatus::Draft]);

        $this->expectException(RaffleNotCorrectable::class);

        $this->correct($stale, prize: 'Outro nome');
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function correctionsThatMoveTheTier(): array
    {
        return [
            'free to basic by quantity' => [11, 500],
            'free to basic by price' => [10, 10_001],
        ];
    }

    #[DataProvider('correctionsThatMoveTheTier')]
    public function testRefusesAFreeRaffleThatWouldBecomeBasicBecauseThatNeedsTheFee(int $total, int $priceCents): void
    {
        $raffle = $this->freeRaffle();

        try {
            $this->correct($raffle, total: $total, priceCents: $priceCents);

            $this->fail('A correction that moves the tier was accepted.');
        } catch (CorrectionChangesStructure $exception) {
            $this->assertSame('total_numbers', $exception->field());
        }

        $this->assertSame(10, $raffle->fresh()->total_numbers);
        $this->assertSame(500, $raffle->fresh()->number_price_cents);
    }

    public function testRefusesABasicRaffleThatWouldBecomeAdvanced(): void
    {
        $raffle = $this->quotaRaffle(['total_numbers' => 200, 'number_price_cents' => 250]);

        $this->expectException(CorrectionChangesStructure::class);

        $this->correct($raffle, total: 200, priceCents: 5_001);
    }

    public function testRefusesABasicRaffleThatWouldBecomeFree(): void
    {
        $raffle = $this->quotaRaffle(['total_numbers' => 200, 'number_price_cents' => 250]);

        $this->expectException(CorrectionChangesStructure::class);

        $this->correct($raffle, total: 10, priceCents: 250);
    }

    public function testRefusesARaffleOfFixedNumbersThatWouldGrowPastWhatTheModalityAllows(): void
    {
        $raffle = Raffle::factory()->active()->create([
            'modality' => RaffleModality::FixedNumbers,
            'total_numbers' => 100,
            'number_price_cents' => 500,
            'tier' => RaffleTier::Basic,
        ]);

        $this->expectException(CorrectionChangesStructure::class);

        $this->correct($raffle, total: 101, priceCents: 500);
    }

    public function testRefusesAQuantityBelowTheHighestNumberThatAlreadyHasATicket(): void
    {
        $raffle = $this->freeRaffle(['max_simultaneous_reservations' => 10]);
        $purchase = Purchase::factory()->paid()->for($raffle)->create(['quantity' => 1]);
        Ticket::factory()->for($purchase)->create(['number' => 7]);

        try {
            $this->correct($raffle, total: 7);

            $this->fail('A quantity below the numbers in use was accepted.');
        } catch (TotalNumbersBelowUsed $exception) {
            $this->assertSame('total_numbers', $exception->field());
            $this->assertStringContainsString('abaixo de 8', $exception->getMessage());
        }

        $this->assertSame(10, $raffle->fresh()->total_numbers);

        $this->correct($raffle, total: 8);

        $this->assertSame(8, $raffle->fresh()->total_numbers);
    }

    public function testRefusesAQuantityBelowWhatIsSoldOrReservedInARaffleOfQuotas(): void
    {
        $raffle = $this->quotaRaffle();
        Purchase::factory()->paid()->for($raffle)->create(['quantity' => 20, 'amount_cents' => 5_000]);
        Purchase::factory()->for($raffle)->create(['status' => PurchaseStatus::Reserved, 'quantity' => 10, 'amount_cents' => 2_500]);

        try {
            $this->correct($raffle, total: 29, priceCents: 250);

            $this->fail('A quantity below what is sold or reserved was accepted.');
        } catch (TotalNumbersBelowUsed $exception) {
            $this->assertStringContainsString('abaixo de 30', $exception->getMessage());
        }
    }

    public function testDoesNotCountWhatWasReleasedOrExpired(): void
    {
        $raffle = $this->quotaRaffle();
        Purchase::factory()->expired()->for($raffle)->create(['quantity' => 50, 'amount_cents' => 12_500]);
        Purchase::factory()->for($raffle)->create(['status' => PurchaseStatus::Released, 'quantity' => 50, 'amount_cents' => 12_500]);

        $this->correct($raffle, total: 100, priceCents: 250);

        $this->assertSame(100, $raffle->fresh()->total_numbers);
    }

    public function testLaterEditsOfTheModelAreNotAuditedByThemselves(): void
    {
        config(['audit.console' => true]);
        $raffle = $this->freeRaffle();
        $this->correct($raffle, prize: 'Novo nome');
        $before = Audit::query()->count();

        $raffle->fresh()->update(['description' => 'Outra descrição.']);

        $this->assertSame($before, Audit::query()->count());
    }

    public function testEditingADraftIsNotAudited(): void
    {
        config(['audit.console' => true]);
        $draft = Raffle::factory()->create();

        $draft->update(['prize_name' => 'Outro nome']);

        $this->assertSame(0, Audit::query()->count());
    }

    /**
     * Create a raffle of fixed numbers on sale in the free tier, with 10 numbers of R$ 5,00.
     *
     * @param array<string, mixed> $attributes
     */
    private function freeRaffle(array $attributes = []): Raffle
    {
        return Raffle::factory()->active()->create([
            'prize_name' => 'Cesta de café',
            'modality' => RaffleModality::FixedNumbers,
            'total_numbers' => 10,
            'number_price_cents' => 500,
            'tier' => RaffleTier::Free,
            'max_simultaneous_reservations' => 10,
            ...$attributes,
        ]);
    }

    /**
     * Create a raffle of quotas on sale in the basic tier, with 200 quotas of R$ 2,50.
     *
     * @param array<string, mixed> $attributes
     */
    private function quotaRaffle(array $attributes = []): Raffle
    {
        return Raffle::factory()->active()->create([
            'prize_name' => 'Moto',
            'modality' => RaffleModality::RandomQuotas,
            'total_numbers' => 200,
            'number_price_cents' => 250,
            'tier' => RaffleTier::Basic,
            'max_simultaneous_reservations' => 50,
            ...$attributes,
        ]);
    }

    /**
     * Correct the raffle with the action under test. What is not given stays as the raffle has it.
     */
    private function correct(Raffle $raffle, ?string $prize = null, ?int $total = null, ?int $priceCents = null, string $reason = 'Correção pedida pelo organizador.'): Raffle
    {
        return app(CorrectPublishedRaffleAction::class)->handle($raffle, new RaffleCorrectionDto(
            $prize ?? $raffle->prize_name,
            $total ?? $raffle->total_numbers,
            $priceCents ?? $raffle->number_price_cents,
            $reason,
        ));
    }
}
