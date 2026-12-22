<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\RegisterRaffleResultAction;
use App\DTOs\Raffles\RaffleResultDto;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Raffles\RaffleResultAlreadyRegistered;
use App\Exceptions\Raffles\WinningNumberNotPaid;
use App\Exceptions\Raffles\WinningNumberNotSold;
use App\Exceptions\Tickets\NumberOutOfRange;
use App\Exceptions\Tickets\RaffleNotOnSale;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use App\Notifications\Raffles\RaffleWon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegisterRaffleResultActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{PurchaseStatus}>
     */
    public static function statusesThatAreNotPaid(): array
    {
        return [
            'reserved' => [PurchaseStatus::Reserved],
            'under review' => [PurchaseStatus::UnderReview],
        ];
    }

    /**
     * @return array<string, array{int}>
     */
    public static function numbersOutsideTheRaffle(): array
    {
        return [
            'below the first' => [-1],
            'right above the last' => [10],
            'far above' => [500],
        ];
    }

    public function testClosesTheRaffleWithTheResultThatTheOrganizerDeclared(): void
    {
        $this->travelTo(Carbon::parse('2027-01-20 15:00:00'));
        $raffle = $this->raffle();
        $winner = $this->holdNumber($raffle, 7, PurchaseStatus::Paid);

        $result = $this->register($raffle, 7, 'Loteria Federal, 1º prêmio');

        $fresh = $raffle->fresh();
        $this->assertTrue($result->is($raffle));
        $this->assertSame(RaffleStatus::Closed, $fresh->status);
        $this->assertSame(7, $fresh->winning_number);
        $this->assertSame($winner->id, $fresh->winner_purchase_id);
        $this->assertSame('2027-01-20 15:00:00', $fresh->drawn_at->toDateTimeString());
        $this->assertSame('Loteria Federal, 1º prêmio', $fresh->draw_note);
    }

    public function testKeepsNoNoteWhenTheOrganizerLeavesItEmpty(): void
    {
        $raffle = $this->raffle();
        $this->holdNumber($raffle, 1, PurchaseStatus::Paid);

        $this->register($raffle, 1, '   ');

        $this->assertNull($raffle->fresh()->draw_note);
    }

    public function testAcceptsTheFirstAndTheLastNumberOfTheRaffle(): void
    {
        $first = $this->raffle();
        $this->holdNumber($first, 0, PurchaseStatus::Paid);
        $last = $this->raffle();
        $this->holdNumber($last, 9, PurchaseStatus::Paid);

        $this->assertSame(0, $this->register($first, 0)->winning_number);
        $this->assertSame(9, $this->register($last, 9)->winning_number);
    }

    public function testTheWinnerOfARaffleOfQuotasIsTheOneWhoGotTheNumberAfterPaying(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas);
        $winner = $this->holdNumber($raffle, 4, PurchaseStatus::Paid);

        $this->register($raffle, 4);

        $this->assertSame($winner->id, $raffle->fresh()->winner_purchase_id);
    }

    #[DataProvider('numbersOutsideTheRaffle')]
    public function testRefusesANumberThatDoesNotExistAndSaysTheValidRange(int $number): void
    {
        $raffle = $this->raffle();

        try {
            $this->register($raffle, $number);

            $this->fail('A number outside the raffle was accepted.');
        } catch (NumberOutOfRange $exception) {
            $this->assertStringContainsString('0 a 9', $exception->getMessage());
            $this->assertSame('winning_number', $exception->field());
        }

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testRefusesANumberThatNobodyBoughtAndTellsTheOrganizerToApplyTheirOwnRule(): void
    {
        $raffle = $this->raffle();

        try {
            $this->register($raffle, 5);

            $this->fail('A number that was not sold was accepted.');
        } catch (WinningNumberNotSold $exception) {
            $this->assertSame('winning_number', $exception->field());
            $this->assertStringContainsString('vale o próximo', $exception->getMessage());
        }

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
        $this->assertNull($raffle->fresh()->winning_number);
    }

    #[DataProvider('statusesThatAreNotPaid')]
    public function testRefusesANumberWhosePaymentWasNotConfirmedYet(PurchaseStatus $status): void
    {
        $raffle = $this->raffle();
        $this->holdNumber($raffle, 5, $status);

        try {
            $this->register($raffle, 5);

            $this->fail('A number that was not paid was accepted.');
        } catch (WinningNumberNotPaid $exception) {
            $this->assertStringContainsString('Dê baixa', $exception->getMessage());
        }

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testDoesNotReleaseAnythingWhenTheResultIsRefused(): void
    {
        $raffle = $this->raffle();
        $reserved = $this->holdNumber($raffle, 2, PurchaseStatus::Reserved);

        try {
            $this->register($raffle, 5);
        } catch (WinningNumberNotSold) {
            // the refusal is what this test is about
        }

        $this->assertSame(PurchaseStatus::Reserved, $reserved->fresh()->status);
        $this->assertSame(1, $raffle->tickets()->count());
    }

    public function testTheResultCannotBeRegisteredTwiceNorChanged(): void
    {
        $raffle = $this->raffle();
        $first = $this->holdNumber($raffle, 7, PurchaseStatus::Paid);
        $this->holdNumber($raffle, 2, PurchaseStatus::Paid);
        $this->register($raffle, 7, 'primeira');

        try {
            $this->register($raffle->fresh(), 2, 'segunda');

            $this->fail('A second result was registered.');
        } catch (RaffleResultAlreadyRegistered $exception) {
            $this->assertSame('winning_number', $exception->field());
        }

        $fresh = $raffle->fresh();
        $this->assertSame(7, $fresh->winning_number);
        $this->assertSame($first->id, $fresh->winner_purchase_id);
        $this->assertSame('primeira', $fresh->draw_note);
    }

    public function testSeesThatAnotherRequestAlreadyClosedTheRaffle(): void
    {
        $raffle = $this->raffle();
        $this->holdNumber($raffle, 7, PurchaseStatus::Paid);
        Raffle::query()->whereKey($raffle->id)->update(['status' => 'closed']);

        $this->expectException(RaffleResultAlreadyRegistered::class);

        $this->register($raffle, 7);
    }

    public function testADraftHasNoResultToRegister(): void
    {
        $draft = Raffle::factory()->create();

        $this->expectException(RaffleNotOnSale::class);

        $this->register($draft, 1);
    }

    public function testReleasesTheReservationsThatWereNotPaidButKeepsTheOnesUnderReviewAndThePaidOnes(): void
    {
        $raffle = $this->raffle();
        $this->holdNumber($raffle, 7, PurchaseStatus::Paid);
        $reserved = $this->holdNumber($raffle, 2, PurchaseStatus::Reserved);
        $review = $this->holdNumber($raffle, 3, PurchaseStatus::UnderReview);
        $paid = $this->holdNumber($raffle, 4, PurchaseStatus::Paid);

        $this->register($raffle, 7);

        $this->assertSame(PurchaseStatus::Released, $reserved->fresh()->status);
        $this->assertNull($reserved->fresh()->expires_at);
        $this->assertSame(0, $reserved->tickets()->count());
        $this->assertSame(PurchaseStatus::UnderReview, $review->fresh()->status);
        $this->assertSame(1, $review->tickets()->count());
        $this->assertSame(PurchaseStatus::Paid, $paid->fresh()->status);
        $this->assertSame(1, $paid->tickets()->count());
    }

    public function testReleasesTheQuotasThatWereReserved(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas);
        $this->holdNumber($raffle, 4, PurchaseStatus::Paid);
        $reserved = Purchase::factory()->for($raffle)->create(['quantity' => 3]);

        $this->register($raffle, 4);

        $this->assertSame(PurchaseStatus::Released, $reserved->fresh()->status);
    }

    public function testOnlyTouchesTheReservationsOfThisRaffle(): void
    {
        $raffle = $this->raffle();
        $this->holdNumber($raffle, 7, PurchaseStatus::Paid);
        $other = $this->holdNumber($this->raffle(), 2, PurchaseStatus::Reserved);

        $this->register($raffle, 7);

        $this->assertSame(PurchaseStatus::Reserved, $other->fresh()->status);
        $this->assertSame(1, $other->tickets()->count());
    }

    /**
     * Create a raffle on sale of the given modality with 10 numbers.
     */
    private function raffle(RaffleModality $modality = RaffleModality::FixedNumbers): Raffle
    {
        return Raffle::factory()->active()->create([
            'modality' => $modality,
            'total_numbers' => 10,
            'max_simultaneous_reservations' => 10,
        ]);
    }

    /**
     * Make a purchase with the given status hold a number of the raffle.
     */
    private function holdNumber(Raffle $raffle, int $number, PurchaseStatus $status): Purchase
    {
        $purchase = Purchase::factory()->for($raffle)->create(['status' => $status, 'quantity' => 1]);
        Ticket::factory()->for($purchase)->create(['number' => $number]);

        return $purchase;
    }

    /**
     * Register the result with the action under test.
     */
    private function register(Raffle $raffle, int $number, ?string $note = null): Raffle
    {
        return app(RegisterRaffleResultAction::class)->handle($raffle, new RaffleResultDto($number, $note));
    }

    public function testTellsTheWinnerByEmailOnlyOnce(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $winner = $this->holdNumber($raffle, 7, PurchaseStatus::Paid);
        $winner->update(['buyer_email' => 'maria@example.com', 'buyer_name' => 'Maria Silva']);
        $this->holdNumber($raffle, 2, PurchaseStatus::Paid);

        $this->register($raffle, 7);
        try {
            $this->register($raffle->fresh(), 2);
        } catch (RaffleResultAlreadyRegistered) {
            // the second attempt is refused and must not warn anyone
        }

        Notification::assertSentOnDemandTimes(RaffleWon::class, 1);
        Notification::assertSentOnDemand(
            RaffleWon::class,
            fn (RaffleWon $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === ['maria@example.com' => 'Maria Silva']
                && $notification->purchase->is($winner),
        );
    }

    public function testTellsNobodyWhenTheResultIsRefused(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $this->holdNumber($raffle, 5, PurchaseStatus::UnderReview);

        foreach ([5, 9, 500] as $number) {
            try {
                $this->register($raffle, $number);
            } catch (WinningNumberNotPaid|WinningNumberNotSold|NumberOutOfRange) {
                // the refusal is what this test is about
            }
        }

        Notification::assertNothingSent();
    }
}
