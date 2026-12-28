<?php

namespace Tests\Feature\Models;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\Ticket;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RaffleTest extends TestCase
{
    use RefreshDatabase;

    public function testStartsAsADraftWithTheDefaultReservationRules(): void
    {
        $raffle = $this->bareRaffle();

        $this->assertSame(RaffleStatus::Draft, $raffle->status);
        $this->assertSame(Raffle::DEFAULT_RESERVATION_EXPIRY_HOURS, $raffle->reservation_expiry_hours);
        $this->assertSame(Raffle::DEFAULT_MAX_SIMULTANEOUS_RESERVATIONS, $raffle->max_simultaneous_reservations);
    }

    public function testKeepsTheDatabaseDefaultsEqualToTheModelOnes(): void
    {
        $id = $this->bareRaffle()->id;

        $stored = Raffle::query()->findOrFail($id);

        $this->assertSame(RaffleStatus::Draft, $stored->status);
        $this->assertSame(Raffle::DEFAULT_RESERVATION_EXPIRY_HOURS, $stored->reservation_expiry_hours);
        $this->assertSame(Raffle::DEFAULT_MAX_SIMULTANEOUS_RESERVATIONS, $stored->max_simultaneous_reservations);
    }

    public function testCastsTheStoredAttributes(): void
    {
        $raffle = Raffle::factory()->active()->create(['expected_draw_date' => '2027-02-01'])->fresh();

        $this->assertSame(RaffleStatus::Active, $raffle->status);
        $this->assertSame(RaffleModality::FixedNumbers, $raffle->modality);
        $this->assertSame(RaffleTier::Free, $raffle->tier);
        $this->assertSame('2027-02-01', $raffle->expected_draw_date->toDateString());
        $this->assertNotNull($raffle->published_at);
    }

    public function testAllowsADraftWithOnlyTheFirstStepFilled(): void
    {
        $raffle = Raffle::factory()->firstStepOnly()->create()->fresh();

        $this->assertNull($raffle->modality);
        $this->assertNull($raffle->total_numbers);
        $this->assertNull($raffle->number_price_cents);
        $this->assertNull($raffle->tier);
    }

    public function testBelongsToItsCompanyAndOptionallyToAReceivingAccount(): void
    {
        $company = Company::factory()->create();
        $account = ReceivingAccount::factory()->for($company)->default()->create();
        $raffle = Raffle::factory()->for($company)->create(['receiving_account_id' => $account->id]);

        $this->assertTrue($raffle->company->is($company));
        $this->assertTrue($raffle->receivingAccount->is($account));
        $this->assertTrue($company->raffles->first()->is($raffle));
    }

    public function testDeletesTheRafflesWhenTheCompanyIsDeleted(): void
    {
        $raffle = Raffle::factory()->create();

        Company::findOrFail($raffle->company_id)->delete();

        $this->assertDatabaseMissing('raffles', ['id' => $raffle->id]);
    }

    public function testDoesNotAllowDeletingAReceivingAccountThatARaffleUses(): void
    {
        $account = ReceivingAccount::factory()->default()->create();
        Raffle::factory()->for($account->company)->create(['receiving_account_id' => $account->id]);

        $this->expectException(QueryException::class);

        $account->delete();
    }

    public function testNumbersGoFromZeroToTheTotalMinusOne(): void
    {
        $raffle = Raffle::factory()->make(['total_numbers' => 100]);

        $this->assertSame(0, Raffle::FIRST_NUMBER);
        $this->assertSame(99, $raffle->lastNumber());
    }

    public function testHasNoLastNumberWhileTheQuantityIsNotSet(): void
    {
        $this->assertNull(Raffle::factory()->firstStepOnly()->make()->lastNumber());
    }

    public function testWritesTheNumbersPaddedToTheWidthOfTheLastOne(): void
    {
        $this->assertSame('7', Raffle::factory()->make(['total_numbers' => 10])->formatNumber(7));
        $this->assertSame('07', Raffle::factory()->make(['total_numbers' => 100])->formatNumber(7));
        $this->assertSame('99', Raffle::factory()->make(['total_numbers' => 100])->formatNumber(99));
        $this->assertSame('007', Raffle::factory()->make(['total_numbers' => 101])->formatNumber(7));
        $this->assertSame('007', Raffle::factory()->make(['total_numbers' => 1_000])->formatNumber(7));
        $this->assertSame('09999', Raffle::factory()->make(['total_numbers' => 100_000])->formatNumber(9_999));
    }

    public function testBuildsTheSlugFromThePrizeWithARandomSuffix(): void
    {
        $this->assertMatchesRegularExpression('/^cesta-de-cafe-[a-z0-9]{6}$/', Raffle::uniqueSlugFor('Cesta de Café!'));
        $this->assertMatchesRegularExpression('/^sorteio-[a-z0-9]{6}$/', Raffle::uniqueSlugFor('***'));
    }

    public function testTriesAnotherSuffixWhenTheSlugIsAlreadyTaken(): void
    {
        Raffle::factory()->create(['slug' => 'cesta-aaaaaa']);
        $suffixes = ['AAAAAA', 'BBBBBB'];
        Str::createRandomStringsUsing(function () use (&$suffixes): string {
            return array_shift($suffixes);
        });

        try {
            $slug = Raffle::uniqueSlugFor('Cesta');
        } finally {
            Str::createRandomStringsNormally();
        }

        $this->assertSame('cesta-bbbbbb', $slug);
    }

    public function testRejectsTwoRafflesWithTheSameSlug(): void
    {
        Raffle::factory()->create(['slug' => 'cesta-aaaaaa']);

        $this->expectException(QueryException::class);

        Raffle::factory()->create(['slug' => 'cesta-aaaaaa']);
    }

    /**
     * Save a raffle with only what is required, so the defaults of the model and of the database are the
     * ones being looked at.
     */
    private function bareRaffle(): Raffle
    {
        $raffle = Company::factory()->create()->raffles()->make(['prize_name' => 'Cesta de café'])->forceFill(['slug' => 'cesta-de-cafe-abc123']);
        $raffle->save();

        return $raffle;
    }

    public function testHasEverythingAvailableWhenNothingWasBought(): void
    {
        $raffle = Raffle::factory()->active()->create(['total_numbers' => 10]);

        $this->assertSame(['total' => 10, 'sold' => 0, 'held' => 0, 'available' => 10], $raffle->availability());
    }

    public function testCountsWhatWasSoldWhatIsHeldAndWhatIsLeft(): void
    {
        $raffle = Raffle::factory()->active()->create(['total_numbers' => 10]);
        Purchase::factory()->paid()->for($raffle)->create(['quantity' => 3]);
        Purchase::factory()->for($raffle)->create(['quantity' => 2]);
        Purchase::factory()->underReview()->for($raffle)->create(['quantity' => 1]);
        Purchase::factory()->expired()->for($raffle)->create(['quantity' => 5]);
        Purchase::factory()->paid()->create(['quantity' => 4]);

        $this->assertSame(['total' => 10, 'sold' => 3, 'held' => 3, 'available' => 4], $raffle->availability());
    }

    public function testNeverReportsANegativeAvailability(): void
    {
        $raffle = Raffle::factory()->active()->create(['total_numbers' => 5]);
        Purchase::factory()->paid()->for($raffle)->create(['quantity' => 4]);
        Purchase::factory()->for($raffle)->create(['quantity' => 4]);

        $this->assertSame(0, $raffle->availability()['available']);
    }

    public function testListsTheStateOfEachNumberThatIsHeldWithoutSayingWhoHoldsIt(): void
    {
        $raffle = Raffle::factory()->active()->create(['total_numbers' => 10]);
        $paid = Purchase::factory()->paid()->for($raffle)->create();
        $reserved = Purchase::factory()->for($raffle)->create();
        $review = Purchase::factory()->underReview()->for($raffle)->create();
        Ticket::factory()->for($paid)->create(['number' => 1]);
        Ticket::factory()->for($reserved)->create(['number' => 4]);
        Ticket::factory()->for($review)->create(['number' => 7]);
        Ticket::factory()->create(['number' => 2]);

        $this->assertSame(
            [1 => PurchaseStatus::Paid, 4 => PurchaseStatus::Reserved, 7 => PurchaseStatus::UnderReview],
            $raffle->numberStates(),
        );
    }

    public function testListsNoStatesWhenNoNumberIsHeld(): void
    {
        $this->assertSame([], Raffle::factory()->active()->create()->numberStates());
    }

    public function testWritesMoneyTheBrazilianWay(): void
    {
        $this->assertSame('0,05', Raffle::formatReais(5));
        $this->assertSame('2,50', Raffle::formatReais(250));
        $this->assertSame('1.234,56', Raffle::formatReais(123_456));
        $this->assertSame('1.000.000,00', Raffle::formatReais(100_000_000));
    }

    public function testAClosedRaffleHasTheResultAsStructuredData(): void
    {
        $raffle = Raffle::factory()->closed(7)->create()->fresh();

        $this->assertSame(RaffleStatus::Closed, $raffle->status);
        $this->assertTrue($raffle->isClosed());
        $this->assertSame(7, $raffle->winning_number);
        $this->assertSame('Loteria Federal', $raffle->draw_note);
        $this->assertNotNull($raffle->drawn_at);
        $this->assertSame(7, $raffle->winnerPurchase->tickets()->firstOrFail()->number);
        $this->assertSame('Encerrado', $raffle->status->label());
    }

    public function testARaffleThatWasNotDrawnHasNoResult(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $this->assertFalse($raffle->isClosed());
        $this->assertNull($raffle->winning_number);
        $this->assertNull($raffle->winnerPurchase);
        $this->assertNull($raffle->drawn_at);
    }

    public function testDeletesAClosedRaffleTogetherWithTheWinnerPurchase(): void
    {
        $raffle = Raffle::factory()->closed()->create();
        $winner = $raffle->winnerPurchase;

        $raffle->delete();

        $this->assertDatabaseMissing('raffles', ['id' => $raffle->id]);
        $this->assertDatabaseMissing('purchases', ['id' => $winner->id]);
    }

    public function testDeletesTheCompanyWithItsClosedRaffles(): void
    {
        $raffle = Raffle::factory()->closed()->create();

        Company::findOrFail($raffle->company_id)->delete();

        $this->assertDatabaseMissing('raffles', ['id' => $raffle->id]);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function typedPrices(): array
    {
        return [
            'whole reais' => ['5', 500],
            'comma with two places' => ['5,00', 500],
            'dot with two places' => ['12.30', 1230],
            'one decimal place is tenths' => ['5,5', 550],
            'a cent' => ['0,01', 1],
            'thousands of reais' => ['1000', 100_000],
            'the highest allowed' => ['10000,00', 1_000_000],
        ];
    }

    #[DataProvider('typedPrices')]
    public function testTurnsAPriceTypedInReaisIntoCents(string $typed, int $cents): void
    {
        $this->assertSame($cents, Raffle::parseReais($typed));
        $this->assertSame(Raffle::formatReais($cents), Raffle::formatReais(Raffle::parseReais($typed)));
    }

    public function testTheTimeLimitIsSixMonthsAfterThePublication(): void
    {
        $raffle = Raffle::factory()->active()->create(['published_at' => Carbon::parse('2027-01-15 10:30:00')]);

        $this->assertSame('2027-07-15 10:30:00', $raffle->fresh()->timeCapAt()->toDateTimeString());
    }

    public function testTheTimeLimitOfADayAtTheEndOfAMonthDoesNotOverflowIntoTheNextMonth(): void
    {
        $raffle = Raffle::factory()->active()->create(['published_at' => Carbon::parse('2026-08-31 10:00:00')]);

        $this->assertSame('2027-02-28 10:00:00', $raffle->fresh()->timeCapAt()->toDateTimeString());
    }

    public function testADraftHasNoTimeLimit(): void
    {
        $this->assertNull(Raffle::factory()->create()->fresh()->timeCapAt());
    }

    public function testTheFreeTierPaysNoActivationFee(): void
    {
        $raffle = Raffle::factory()->make(['tier' => RaffleTier::Free, 'total_numbers' => 10, 'number_price_cents' => 10_000]);

        $this->assertSame(0, $raffle->activationFeeCents());
    }

    public function testAPaidTierPaysTheFeeOfItsBand(): void
    {
        $basic = Raffle::factory()->make(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);
        $advanced = Raffle::factory()->make(['tier' => RaffleTier::Advanced, 'total_numbers' => 700, 'number_price_cents' => 10_000]);

        $this->assertSame(10_000, $basic->activationFeeCents());
        $this->assertSame(75_000, $advanced->activationFeeCents());
    }

    public function testThereIsNoFeeWhileTheTierIsNotKnown(): void
    {
        $this->assertNull(Raffle::factory()->make(['tier' => null, 'total_numbers' => null, 'number_price_cents' => null])->activationFeeCents());
    }
}
