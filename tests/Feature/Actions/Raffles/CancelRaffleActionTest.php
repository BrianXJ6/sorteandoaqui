<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\CancelRaffleAction;
use App\Actions\Raffles\PublishRaffleAction;
use App\Actions\Raffles\RegisterRaffleResultAction;
use App\Actions\Tickets\ReserveNumbersAction;
use App\DTOs\Raffles\RaffleResultDto;
use App\DTOs\Tickets\ReserveNumbersDto;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Raffles\FreeRaffleAlreadyActive;
use App\Exceptions\Raffles\RaffleNotCancellable;
use App\Exceptions\Tickets\RaffleNotOnSale;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\Ticket;
use App\Notifications\Raffles\RaffleCancelled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CancelRaffleActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function rafflesThatCannotBeCancelled(): array
    {
        return [
            'a draft' => ['draft'],
            'a closed raffle' => ['closed'],
        ];
    }

    public function testCancelsARaffleThatIsOnSaleAndRecordsWhen(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-20 15:00:00'));
        $raffle = Raffle::factory()->active()->create();

        $result = $this->cancel($raffle);

        $this->assertTrue($result->is($raffle));
        $this->assertSame(RaffleStatus::Cancelled, $raffle->fresh()->status);
        $this->assertTrue($raffle->fresh()->isCancelled());
        $this->assertSame('2027-01-20 15:00:00', $raffle->fresh()->cancelled_at->toDateTimeString());
    }

    public function testReleasesTheReservationsThatWereNotPaidAndKeepsThePaidAndTheOnesUnderReview(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create();
        $reserved = $this->hold($raffle, 1, PurchaseStatus::Reserved);
        $review = $this->hold($raffle, 2, PurchaseStatus::UnderReview);
        $paid = $this->hold($raffle, 3, PurchaseStatus::Paid);

        $this->cancel($raffle);

        $this->assertSame(PurchaseStatus::Released, $reserved->fresh()->status);
        $this->assertSame(0, $reserved->tickets()->count());
        $this->assertSame(PurchaseStatus::UnderReview, $review->fresh()->status);
        $this->assertSame(PurchaseStatus::Paid, $paid->fresh()->status);
        $this->assertSame(1, $paid->tickets()->count());
    }

    public function testWarnsOnceEveryBuyerWhoPaidSaidTheyPaidOrHeldNumbersAndNobodyElse(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create();
        $reserved = $this->hold($raffle, 1, PurchaseStatus::Reserved, 'reservou@example.com');
        $review = $this->hold($raffle, 2, PurchaseStatus::UnderReview, 'avisou@example.com');
        $paid = $this->hold($raffle, 3, PurchaseStatus::Paid, 'pagou@example.com');
        Purchase::factory()->expired()->for($raffle)->create(['buyer_email' => 'venceu@example.com']);
        Purchase::factory()->for($raffle)->create(['status' => PurchaseStatus::Released, 'buyer_email' => 'liberada@example.com']);

        $this->cancel($raffle);

        Notification::assertSentOnDemandTimes(RaffleCancelled::class, 3);
        foreach ([$reserved, $review, $paid] as $purchase) {
            Notification::assertSentOnDemand(
                RaffleCancelled::class,
                fn (RaffleCancelled $notification, array $channels, object $notifiable): bool => array_key_first($notifiable->routes['mail']) === $purchase->buyer_email
                    && $notification->purchase->is($purchase),
            );
        }
    }

    public function testCancellingAgainChangesNothingAndWarnsNobodyAgain(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-20 15:00:00'));
        $raffle = Raffle::factory()->active()->create();
        $this->hold($raffle, 3, PurchaseStatus::Paid);
        $this->cancel($raffle);
        $this->travelTo(Carbon::parse('2027-01-21 09:00:00'));

        $this->cancel($raffle->fresh());

        Notification::assertSentOnDemandTimes(RaffleCancelled::class, 1);
        $this->assertSame('2027-01-20 15:00:00', $raffle->fresh()->cancelled_at->toDateTimeString());
    }

    #[DataProvider('rafflesThatCannotBeCancelled')]
    public function testRefusesWhatIsNotOnSaleAndWarnsNobody(string $kind): void
    {
        Notification::fake();
        $raffle = $kind === 'draft' ? Raffle::factory()->create() : Raffle::factory()->closed()->create();
        $status = $raffle->status;

        try {
            $this->cancel($raffle);

            $this->fail('A raffle that was not on sale was cancelled.');
        } catch (RaffleNotCancellable $exception) {
            $this->assertSame('raffle', $exception->field());
        }

        $this->assertSame($status, $raffle->fresh()->status);
        Notification::assertNothingSent();
    }

    public function testDecidesFromTheCurrentStateAndNotFromAStaleCopy(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create();
        $stale = Raffle::query()->findOrFail($raffle->id);
        Raffle::query()->whereKey($raffle->id)->update(['status' => RaffleStatus::Closed]);

        $this->expectException(RaffleNotCancellable::class);

        $this->cancel($stale);
    }

    public function testAfterTheCancellationNothingCanBeSoldOrDeclared(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create(['total_numbers' => 10]);
        $this->cancel($raffle);

        $this->expectException(RaffleNotOnSale::class);

        app(ReserveNumbersAction::class)->handle($raffle->fresh(), new ReserveNumbersDto('Maria', 'maria@example.com', null, [1]));
    }

    public function testFreesTheSlotOfTheFreeRaffleThatIsOnSaleSoAnotherCanBePublished(): void
    {
        Notification::fake();
        $company = Company::factory()->create();
        ReceivingAccount::factory()->for($company)->default()->create();
        $first = Raffle::factory()->active()->for($company)->create();
        $second = Raffle::factory()->for($company)->create();

        try {
            app(PublishRaffleAction::class)->handle($second);

            $this->fail('A second free raffle was published while the first was on sale.');
        } catch (FreeRaffleAlreadyActive) {
            // the limit of one free raffle on sale is what this test starts from
        }

        $this->cancel($first);

        $this->assertSame(RaffleStatus::Active, app(PublishRaffleAction::class)->handle($second)->status);
    }

    /**
     * Make a purchase with the given status hold a number of the raffle.
     */
    private function hold(Raffle $raffle, int $number, PurchaseStatus $status, ?string $email = null): Purchase
    {
        $purchase = Purchase::factory()->for($raffle)->create(array_filter([
            'status' => $status,
            'quantity' => 1,
            'buyer_email' => $email,
        ]));
        Ticket::factory()->for($purchase)->create(['number' => $number]);

        return $purchase;
    }

    /**
     * Cancel the raffle with the action under test.
     */
    private function cancel(Raffle $raffle): Raffle
    {
        return app(CancelRaffleAction::class)->handle($raffle);
    }

    public function testAfterTheCancellationNoResultCanBeDeclared(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create();
        $purchase = $this->hold($raffle, 3, PurchaseStatus::Paid);
        $this->cancel($raffle);

        try {
            app(RegisterRaffleResultAction::class)->handle($raffle->fresh(), new RaffleResultDto(3));

            $this->fail('A result was declared for a raffle that was cancelled.');
        } catch (RaffleNotOnSale $exception) {
            $this->assertSame('raffle', $exception->field());
        }

        $this->assertSame(RaffleStatus::Cancelled, $raffle->fresh()->status);
        $this->assertNull($raffle->fresh()->winning_number);
        $this->assertSame(PurchaseStatus::Paid, $purchase->fresh()->status);
    }
}
