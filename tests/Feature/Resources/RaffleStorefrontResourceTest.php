<?php

namespace Tests\Feature\Resources;

use App\Enums\Raffles\BonusReveal;
use App\Enums\Raffles\RaffleModality;
use App\Http\Resources\Raffles\RaffleStorefrontResource;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\RafflePackage;
use App\Models\RafflePhoto;
use App\Models\RafflePrize;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RaffleStorefrontResourceTest extends TestCase
{
    use RefreshDatabase;

    public function testDescribesARaffleOfFixedNumbersWithTheStateOfEachNumber(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers, total: 10, price: 500);
        $this->hold($raffle, Purchase::factory()->paid()->for($raffle)->create(), 1);
        $this->hold($raffle, Purchase::factory()->for($raffle)->create(), 4);
        $this->hold($raffle, Purchase::factory()->underReview()->for($raffle)->create(), 7);

        $data = $this->storefront($raffle);

        $this->assertSame($raffle->slug, $data['slug']);
        $this->assertSame('Cesta de café', $data['prize_name']);
        $this->assertSame('Padaria do Zé', $data['organizer']);
        $this->assertSame('5,00', $data['number_price']);
        $this->assertSame('fixed_numbers', $data['modality']);
        $this->assertNull($data['shortcuts']);
        $this->assertCount(10, $data['numbers']);
        $this->assertSame(['number' => 0, 'label' => '0', 'state' => 'free'], $data['numbers'][0]);
        $this->assertSame('sold', $data['numbers'][1]['state']);
        $this->assertSame('reserved', $data['numbers'][4]['state']);
        $this->assertSame('under_review', $data['numbers'][7]['state']);
        $this->assertSame('free', $data['numbers'][9]['state']);
    }

    public function testWritesTheNumbersWithTheZerosOfTheRaffle(): void
    {
        $data = $this->storefront($this->raffle(RaffleModality::FixedNumbers, total: 100));

        $this->assertSame('00', $data['numbers'][0]['label']);
        $this->assertSame('99', $data['numbers'][99]['label']);
    }

    public function testDescribesARaffleOfQuotasWithoutAGridAndWithTheShortcuts(): void
    {
        $data = $this->storefront($this->raffle(RaffleModality::RandomQuotas, total: 200, price: 250));

        $this->assertNull($data['numbers']);
        $this->assertSame('random_quotas', $data['modality']);
        $this->assertSame([
            ['quantity' => 10, 'amount' => '25,00', 'full_amount' => null, 'is_promotion' => false],
            ['quantity' => 50, 'amount' => '125,00', 'full_amount' => null, 'is_promotion' => false],
            ['quantity' => 100, 'amount' => '250,00', 'full_amount' => null, 'is_promotion' => false],
        ], $data['shortcuts']);
    }

    public function testTheButtonsAreThePackagesOfTheOrganizerWithTheirPromotions(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas, total: 200, price: 25);
        RafflePackage::factory()->for($raffle)->of(100, 2_000)->create();
        RafflePackage::factory()->for($raffle)->of(50, 1_200)->create();
        RafflePackage::factory()->for($raffle)->of(20)->create();

        $this->assertSame([
            ['quantity' => 20, 'amount' => '5,00', 'full_amount' => null, 'is_promotion' => false],
            ['quantity' => 50, 'amount' => '12,00', 'full_amount' => '12,50', 'is_promotion' => true],
            ['quantity' => 100, 'amount' => '20,00', 'full_amount' => '25,00', 'is_promotion' => true],
        ], $this->storefront($raffle)['shortcuts']);
    }

    public function testAPackageThatCostsTheSameAsTheQuantityTimesThePriceIsNotAPromotion(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas, total: 200, price: 25);
        RafflePackage::factory()->for($raffle)->of(50, 1_250)->create();

        $this->assertSame([['quantity' => 50, 'amount' => '12,50', 'full_amount' => null, 'is_promotion' => false]], $this->storefront($raffle)['shortcuts']);
    }

    public function testDoesNotOfferShortcutsBiggerThanTheRaffle(): void
    {
        $this->assertSame([10, 50], array_column($this->storefront($this->raffle(RaffleModality::RandomQuotas, total: 60))['shortcuts'], 'quantity'));
        $this->assertSame([], $this->storefront($this->raffle(RaffleModality::RandomQuotas, total: 5))['shortcuts']);
    }

    public function testShowsTheProgressOfWhatWasSoldAndSeparatesWhatIsHeld(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas, total: 3);
        Purchase::factory()->paid()->for($raffle)->create(['quantity' => 1]);
        Purchase::factory()->for($raffle)->create(['quantity' => 1]);

        $progress = $this->storefront($raffle)['progress'];

        $this->assertSame(['total' => 3, 'sold' => 1, 'held' => 1, 'available' => 1, 'percent_sold' => 33], $progress);
    }

    public function testStartsWithNothingSold(): void
    {
        $this->assertSame(0, $this->storefront($this->raffle(RaffleModality::FixedNumbers))['progress']['percent_sold']);
    }

    public function testNeverSaysWhoBoughtOrHoldsAnything(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers);
        $purchase = Purchase::factory()->for($raffle)->create(['buyer_name' => 'Fulano Segredo', 'buyer_email' => 'segredo@example.com', 'buyer_phone' => '81999990000']);
        $this->hold($raffle, $purchase, 3);

        $json = json_encode($this->storefront($raffle));

        $this->assertStringNotContainsString('Segredo', $json);
        $this->assertStringNotContainsString('segredo@example.com', $json);
        $this->assertStringNotContainsString('81999990000', $json);
        $this->assertStringNotContainsString($purchase->token, $json);
    }

    public function testShowsTheReservationRulesAndTheExpectedDate(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers, extra: [
            'reservation_expiry_hours' => 6,
            'max_simultaneous_reservations' => 4,
            'expected_draw_date' => '2027-03-10',
        ]);

        $data = $this->storefront($raffle);

        $this->assertSame(['reservation_expiry_hours' => 6, 'max_simultaneous_reservations' => 4], $data['rules']);
        $this->assertSame('2027-03-10', $data['expected_draw_date']);
    }

    public function testHasNoExpectedDateWhenTheOrganizerGaveNone(): void
    {
        $this->assertNull($this->storefront($this->raffle(RaffleModality::FixedNumbers))['expected_draw_date']);
    }

    public function testFormatsThePriceWithDotsAndComma(): void
    {
        $this->assertSame('1.234,56', $this->storefront($this->raffle(RaffleModality::FixedNumbers, price: 123_456))['number_price']);
    }

    public function testListsThePhotosOfThePrizeWithTheCoverFirst(): void
    {
        Storage::fake();
        $raffle = $this->raffle(RaffleModality::FixedNumbers);
        RafflePhoto::factory()->for($raffle)->create(['path' => 'raffles/1/capa.jpg']);
        RafflePhoto::factory()->for($raffle)->create(['path' => 'raffles/1/segunda.jpg']);

        $this->assertSame([Storage::url('raffles/1/capa.jpg'), Storage::url('raffles/1/segunda.jpg')], $this->storefront($raffle)['photos']);
    }

    public function testARaffleWithoutPhotosHasAnEmptyList(): void
    {
        $this->assertSame([], $this->storefront($this->raffle(RaffleModality::FixedNumbers))['photos']);
    }

    public function testARaffleWithoutExtraPrizesHasNoBlockOfThem(): void
    {
        $this->assertNull($this->storefront($this->raffle(RaffleModality::FixedNumbers))['extra_prizes']);
    }

    public function testWithTheImmediateRevealABonusNumberShowsUpOnceItIsPaidAndNotBefore(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers, total: 100);
        RafflePrize::factory()->for($raffle)->bonus(7)->create(['name' => 'Vale-compras']);
        RafflePrize::factory()->for($raffle)->bonus(21)->create(['name' => 'Fone']);
        RafflePrize::factory()->for($raffle)->bonus(33)->create(['name' => 'Garrafa']);
        RafflePrize::factory()->for($raffle)->bonus(40)->create(['name' => 'Caneca']);
        $this->hold($raffle, Purchase::factory()->paid()->for($raffle)->create(['buyer_name' => 'Maria da Quaresmeira Zyrkowski']), 7);
        $this->hold($raffle, Purchase::factory()->for($raffle)->create(), 21);
        $this->hold($raffle, Purchase::factory()->underReview()->for($raffle)->create(), 33);

        $prizes = $this->storefront($raffle)['extra_prizes'];

        $this->assertSame('immediate', $prizes['bonus_reveal']);
        $this->assertSame([['number' => '07', 'name' => 'Vale-compras', 'winner' => 'Maria Z.']], $prizes['bonus']);
        $this->assertSame(3, $prizes['bonus_hidden']);
        $this->assertStringNotContainsString('Fone', json_encode($prizes));
        $this->assertStringNotContainsString('Zyrkowski', json_encode($prizes));
    }

    public function testWithTheRevealAtTheCloseNothingShowsUpWhileTheRaffleIsOnSale(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers, total: 100, extra: ['bonus_reveal' => BonusReveal::AtClose]);
        RafflePrize::factory()->for($raffle)->bonus(7)->create();
        RafflePrize::factory()->for($raffle)->bonus(8)->create();
        $this->hold($raffle, Purchase::factory()->paid()->for($raffle)->create(), 7);

        $prizes = $this->storefront($raffle)['extra_prizes'];

        $this->assertSame([], $prizes['bonus']);
        $this->assertSame(2, $prizes['bonus_hidden']);
    }

    public function testWhenTheRaffleClosesEveryBonusNumberShowsUpAndTheUnsoldOnesHaveNoWinner(): void
    {
        foreach ([BonusReveal::Immediate, BonusReveal::AtClose] as $reveal) {
            $raffle = Raffle::factory()->closed(3)->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 100, 'bonus_reveal' => $reveal]);
            $sold = RafflePrize::factory()->for($raffle)->bonus(7)->create(['name' => 'Vale-compras', 'winner_purchase_id' => Purchase::factory()->paid()->for($raffle)->create(['buyer_name' => 'Ana Souza'])->id]);
            RafflePrize::factory()->for($raffle)->bonus(8)->create(['name' => 'Fone']);

            $prizes = $this->storefront($raffle->fresh())['extra_prizes'];

            $this->assertSame([
                ['number' => '07', 'name' => 'Vale-compras', 'winner' => 'Ana S.'],
                ['number' => '08', 'name' => 'Fone', 'winner' => null],
            ], $prizes['bonus'], $reveal->value);
            $this->assertSame(0, $prizes['bonus_hidden']);
            $this->assertNotNull($sold->id);
        }
    }

    public function testTheRankingListsItsPrizesAlwaysAndItsWinnersOnlyAtTheClose(): void
    {
        $open = $this->raffle(RaffleModality::RandomQuotas, total: 200);
        RafflePrize::factory()->for($open)->ranking(1)->create(['name' => 'Churrasqueira']);
        RafflePrize::factory()->for($open)->ranking(2)->create(['name' => 'Cafeteira']);

        $this->assertSame([
            ['position' => 1, 'name' => 'Churrasqueira', 'winner' => null],
            ['position' => 2, 'name' => 'Cafeteira', 'winner' => null],
        ], $this->storefront($open)['extra_prizes']['ranking']);

        $closed = Raffle::factory()->closed(3)->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 100]);
        RafflePrize::factory()->for($closed)->ranking(2)->create(['name' => 'Cafeteira']);
        RafflePrize::factory()->for($closed)->ranking(1)->create(['name' => 'Churrasqueira', 'winner_purchase_id' => Purchase::factory()->paid()->for($closed)->create(['buyer_name' => 'Bia Tavares'])->id]);

        $this->assertSame([
            ['position' => 1, 'name' => 'Churrasqueira', 'winner' => 'Bia T.'],
            ['position' => 2, 'name' => 'Cafeteira', 'winner' => null],
        ], $this->storefront($closed->fresh())['extra_prizes']['ranking']);
    }

    public function testTheWinnersOfTheExtraPrizesAreNeverShownWhileTheAccountCannotOperate(): void
    {
        $raffle = Raffle::factory()->closed(3)->for(Company::factory()->suspended())->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 100]);
        RafflePrize::factory()->for($raffle)->ranking(1)->create(['winner_purchase_id' => Purchase::factory()->paid()->for($raffle)->create(['buyer_name' => 'Bia Tavares'])->id]);

        $json = json_encode($this->storefront($raffle->fresh())['extra_prizes']);

        $this->assertStringNotContainsString('Bia', $json);
    }

    /**
     * Create a raffle on sale of a company called Padaria do Zé.
     *
     * @param array<string, mixed> $extra
     */
    private function raffle(RaffleModality $modality, int $total = 10, int $price = 500, array $extra = []): Raffle
    {
        return Raffle::factory()->active()->for(Company::factory()->create(['name' => 'Padaria do Zé']))->create([
            'prize_name' => 'Cesta de café',
            'modality' => $modality,
            'total_numbers' => $total,
            'number_price_cents' => $price,
            'max_simultaneous_reservations' => $total,
            ...$extra,
        ]);
    }

    /**
     * Make the purchase hold a number of the raffle.
     */
    private function hold(Raffle $raffle, Purchase $purchase, int $number): void
    {
        Ticket::factory()->for($purchase)->create(['number' => $number]);
    }

    /**
     * Get what the public page shows of the raffle.
     *
     * @return array<string, mixed>
     */
    private function storefront(Raffle $raffle): array
    {
        return RaffleStorefrontResource::make($raffle->load('company'))->resolve();
    }

    public function testSaysWhetherTheRaffleIsOnSaleOrClosed(): void
    {
        $this->assertSame('active', $this->storefront($this->raffle(RaffleModality::FixedNumbers))['status']);

        $closed = Raffle::factory()->closed()->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 10]);

        $this->assertSame('closed', $this->storefront($closed)['status']);
    }

    public function testGivesNoResultWhileTheRaffleIsOnSale(): void
    {
        $this->assertNull($this->storefront($this->raffle(RaffleModality::FixedNumbers))['result']);
    }

    public function testGivesTheResultOfAClosedRaffleWithTheWinnerByTheShortNameOnly(): void
    {
        $raffle = Raffle::factory()->closed(7)->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 100]);
        $raffle->winnerPurchase->update(['buyer_name' => 'Maria da Quaresmeira Zyrkowski', 'buyer_email' => 'maria.zyrkowski@example.com', 'buyer_phone' => '81988887777']);
        $raffle->forceFill(['drawn_at' => '2027-02-10 20:30:00', 'draw_note' => 'Loteria Federal, 1º prêmio'])->save();

        $data = $this->storefront($raffle->fresh());

        $this->assertSame([
            'winning_number' => '07',
            'winner' => 'Maria Z.',
            'drawn_on' => '2027-02-10',
            'draw_note' => 'Loteria Federal, 1º prêmio',
        ], $data['result']);
        $encoded = json_encode($data, JSON_THROW_ON_ERROR);
        foreach (['Zyrkowski', 'Quaresmeira', 'maria.zyrkowski@example.com', '81988887777', $raffle->winnerPurchase->token] as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }
    }

    public function testGivesNoNoteWhenTheOrganizerDidNotWriteOne(): void
    {
        $raffle = Raffle::factory()->closed()->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 10]);
        $raffle->forceFill(['draw_note' => null])->save();

        $this->assertNull($this->storefront($raffle->fresh())['result']['draw_note']);
    }

    public function testSaysTheRaffleIsUnavailableWhileTheAccountIsSuspendedOrBlocked(): void
    {
        foreach ([Company::factory()->suspended(), Company::factory()->blocked()] as $factory) {
            $raffle = Raffle::factory()->active()->for($factory)->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 10]);

            $this->assertSame('unavailable', $this->storefront($raffle)['status']);
        }
    }

    public function testShowsNoResultOfAClosedRaffleWhileTheAccountCannotOperate(): void
    {
        $raffle = Raffle::factory()->closed()->for(Company::factory()->suspended())->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 10]);

        $data = $this->storefront($raffle->fresh());

        $this->assertSame('unavailable', $data['status']);
        $this->assertNull($data['result']);
    }

    public function testTheRaffleOfAnActiveAccountKeepsItsOwnStatus(): void
    {
        $raffle = Raffle::factory()->active()->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 10]);

        $this->assertSame('active', $this->storefront($raffle)['status']);
    }
}
