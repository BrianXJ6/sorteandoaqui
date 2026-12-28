<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\AwardExtraPrizesAction;
use App\Enums\Raffles\RaffleTier;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\RafflePrize;
use App\Models\Ticket;
use App\Notifications\Raffles\ExtraPrizesWon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AwardExtraPrizesActionTest extends TestCase
{
    use RefreshDatabase;

    public function testABonusNumberGoesToWhoHoldsItInAPaidPurchase(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $prize = RafflePrize::factory()->for($raffle)->bonus(7)->create(['name' => 'Vale-compras']);
        $purchase = $this->buy($raffle, 'ana@example.com', [7, 8]);

        $this->award($raffle);

        $this->assertSame($purchase->id, $prize->fresh()->winner_purchase_id);
    }

    public function testABonusNumberThatWasNotSoldHasNoWinner(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $prize = RafflePrize::factory()->for($raffle)->bonus(7)->create();

        $this->award($raffle);

        $this->assertNull($prize->fresh()->winner_purchase_id);
        Notification::assertNothingSent();
    }

    public function testABonusNumberThatIsOnlyReservedOrUnderReviewDoesNotWin(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $reserved = RafflePrize::factory()->for($raffle)->bonus(1)->create();
        $review = RafflePrize::factory()->for($raffle)->bonus(2)->create();
        Ticket::factory()->for(Purchase::factory()->for($raffle)->create())->create(['number' => 1]);
        Ticket::factory()->for(Purchase::factory()->underReview()->for($raffle)->create())->create(['number' => 2]);

        $this->award($raffle);

        $this->assertNull($reserved->fresh()->winner_purchase_id);
        $this->assertNull($review->fresh()->winner_purchase_id);
    }

    public function testTheRankingRewardsWhoBoughtTheMostPaidNumbers(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $first = RafflePrize::factory()->for($raffle)->ranking(1)->create();
        $second = RafflePrize::factory()->for($raffle)->ranking(2)->create();
        $third = RafflePrize::factory()->for($raffle)->ranking(3)->create();
        $ana = $this->buy($raffle, 'ana@example.com', [10, 11]);
        $bia = $this->buy($raffle, 'bia@example.com', [20, 21, 22, 23]);
        $caio = $this->buy($raffle, 'caio@example.com', [30]);

        $this->award($raffle);

        $this->assertSame($bia->id, $first->fresh()->winner_purchase_id);
        $this->assertSame($ana->id, $second->fresh()->winner_purchase_id);
        $this->assertSame($caio->id, $third->fresh()->winner_purchase_id);
    }

    public function testThePurchasesOfTheSamePersonAreSummedWithoutCaringAboutCapitalLetters(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $first = RafflePrize::factory()->for($raffle)->ranking(1)->create();
        $second = RafflePrize::factory()->for($raffle)->ranking(2)->create();
        $firstOfAna = $this->buy($raffle, 'ana@example.com', [1, 2]);
        $this->buy($raffle, 'ANA@Example.com', [3, 4]);
        $bia = $this->buy($raffle, 'bia@example.com', [5, 6, 7]);

        $this->award($raffle);

        $this->assertSame($firstOfAna->id, $first->fresh()->winner_purchase_id);
        $this->assertSame($bia->id, $second->fresh()->winner_purchase_id);
    }

    public function testATieGoesToWhoPaidFirstAndEachPlaceGoesToADifferentPerson(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $first = RafflePrize::factory()->for($raffle)->ranking(1)->create();
        $second = RafflePrize::factory()->for($raffle)->ranking(2)->create();
        $early = $this->buy($raffle, 'cedo@example.com', [1, 2]);
        $late = $this->buy($raffle, 'tarde@example.com', [3, 4]);

        $this->award($raffle);

        $this->assertSame($early->id, $first->fresh()->winner_purchase_id);
        $this->assertSame($late->id, $second->fresh()->winner_purchase_id);
    }

    public function testAPlaceWithNobodyLeftStaysWithoutAWinner(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $first = RafflePrize::factory()->for($raffle)->ranking(1)->create();
        $second = RafflePrize::factory()->for($raffle)->ranking(2)->create();
        $only = $this->buy($raffle, 'ana@example.com', [1]);

        $this->award($raffle);

        $this->assertSame($only->id, $first->fresh()->winner_purchase_id);
        $this->assertNull($second->fresh()->winner_purchase_id);
    }

    public function testOnlyPaidPurchasesCountForTheRanking(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $first = RafflePrize::factory()->for($raffle)->ranking(1)->create();
        $paid = $this->buy($raffle, 'ana@example.com', [1]);
        foreach ([2, 3, 4] as $number) {
            Ticket::factory()->for(Purchase::factory()->underReview()->for($raffle)->create(['buyer_email' => 'bia@example.com']))->create(['number' => $number]);
        }

        $this->award($raffle);

        $this->assertSame($paid->id, $first->fresh()->winner_purchase_id);
    }

    public function testTheNumbersOfAnotherRaffleDoNotCount(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $first = RafflePrize::factory()->for($raffle)->ranking(1)->create();
        $mine = $this->buy($raffle, 'ana@example.com', [1]);
        $this->buy($this->raffle(), 'bia@example.com', [1, 2, 3]);

        $this->award($raffle);

        $this->assertSame($mine->id, $first->fresh()->winner_purchase_id);
    }

    public function testTellsEachWinnerOnceWithAllOfTheirPrizes(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        RafflePrize::factory()->for($raffle)->bonus(7)->create(['name' => 'Vale-compras']);
        RafflePrize::factory()->for($raffle)->ranking(1)->create(['name' => 'Churrasqueira']);
        RafflePrize::factory()->for($raffle)->bonus(9)->create(['name' => 'Fone']);
        $this->buy($raffle, 'ana@example.com', [7, 8, 9]);

        $this->award($raffle);

        Notification::assertSentOnDemandTimes(ExtraPrizesWon::class, 1);
        Notification::assertSentOnDemand(ExtraPrizesWon::class, fn (ExtraPrizesWon $notification, array $channels, object $notifiable): bool => $notification->prizes === ['Vale-compras', 'Churrasqueira', 'Fone']
            && $notifiable->routes['mail'] === ['ana@example.com' => $notification->purchase->buyer_name]);
    }

    public function testAPersonWhoWinsThroughTwoPurchasesIsStillToldOnlyOnce(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        RafflePrize::factory()->for($raffle)->ranking(1)->create(['name' => 'Churrasqueira']);
        RafflePrize::factory()->for($raffle)->bonus(7)->create(['name' => 'Vale-compras']);
        $this->buy($raffle, 'ana@example.com', [1, 2]);
        $this->buy($raffle, 'ANA@example.com', [7]);
        $this->buy($raffle, 'bia@example.com', [3]);

        $this->award($raffle);

        Notification::assertSentOnDemandTimes(ExtraPrizesWon::class, 1);
        Notification::assertSentOnDemand(ExtraPrizesWon::class, fn (ExtraPrizesWon $notification): bool => $notification->prizes === ['Churrasqueira', 'Vale-compras']);
    }

    public function testARaffleWithoutExtraPrizesDoesNothing(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $this->buy($raffle, 'ana@example.com', [1, 2]);

        $this->award($raffle);

        Notification::assertNothingSent();
        $this->assertSame(0, RafflePrize::query()->count());
    }

    /**
     * Run the action under test.
     */
    private function award(Raffle $raffle): void
    {
        app(AwardExtraPrizesAction::class)->handle($raffle);
    }

    /**
     * Create a raffle of 200 numbers.
     */
    private function raffle(): Raffle
    {
        return Raffle::factory()->active()->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);
    }

    /**
     * Create a paid purchase of the given numbers.
     *
     * @param array<int, int> $numbers
     */
    private function buy(Raffle $raffle, string $email, array $numbers): Purchase
    {
        $purchase = Purchase::factory()->paid()->for($raffle)->create(['buyer_email' => $email, 'quantity' => count($numbers)]);

        foreach ($numbers as $number) {
            Ticket::factory()->for($purchase)->create(['number' => $number]);
        }

        return $purchase;
    }
}
