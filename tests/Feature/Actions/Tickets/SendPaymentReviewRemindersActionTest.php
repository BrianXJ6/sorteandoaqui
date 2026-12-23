<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\SendPaymentReviewRemindersAction;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\User;
use App\Notifications\Tickets\PaymentsAwaitingReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendPaymentReviewRemindersActionTest extends TestCase
{
    use RefreshDatabase;

    public function testRemindsEveryoneWhoFollowsTheSalesOnceThePaymentWaitedMoreThanADay(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [$owner, $collaborator, $raffle] = $this->companyWithRaffle();
        $this->waiting($raffle, reportedAt: '2027-01-14 11:59:00');

        $reminded = $this->remind();

        $this->assertSame(1, $reminded);
        Notification::assertSentToTimes($owner, PaymentsAwaitingReview::class, 1);
        Notification::assertSentToTimes($collaborator, PaymentsAwaitingReview::class, 1);
    }

    public function testWaitsUntilTheFirstDayIsOver(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [,, $raffle] = $this->companyWithRaffle();
        $this->waiting($raffle, reportedAt: '2027-01-14 12:00:01');

        $this->assertSame(0, $this->remind());

        Notification::assertNothingSent();
    }

    public function testRemindsAtTheExactMomentTheDayIsOver(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [,, $raffle] = $this->companyWithRaffle();
        $this->waiting($raffle, reportedAt: '2027-01-14 12:00:00');

        $this->assertSame(1, $this->remind());
    }

    public function testTellsHowManyPaymentsWaitInEachRaffleCountingTheYoungerOnesToo(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [$owner, , $raffle] = $this->companyWithRaffle();
        $this->waiting($raffle, reportedAt: '2027-01-13 10:00:00');
        $this->waiting($raffle, reportedAt: '2027-01-15 11:00:00');

        $this->remind();

        Notification::assertSentTo($owner, PaymentsAwaitingReview::class, function (PaymentsAwaitingReview $notification) use ($raffle): bool {
            return count($notification->raffles) === 1
                && $notification->raffles[0]['count'] === 2
                && $notification->raffles[0]['prize_name'] === $raffle->prize_name
                && str_contains($notification->raffles[0]['url'], '/vendas?status=under_review');
        });
    }

    public function testSendsOneEmailPerCompanyEvenWithSeveralRaffles(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [$owner, , $first] = $this->companyWithRaffle();
        $second = Raffle::factory()->active()->for($first->company)->create();
        $this->waiting($first, reportedAt: '2027-01-13 10:00:00');
        $this->waiting($second, reportedAt: '2027-01-13 10:00:00');

        $this->assertSame(1, $this->remind());

        Notification::assertSentToTimes($owner, PaymentsAwaitingReview::class, 1);
        Notification::assertSentTo($owner, PaymentsAwaitingReview::class, fn (PaymentsAwaitingReview $n): bool => count($n->raffles) === 2);
    }

    public function testDoesNotRemindTheSameCompanyAgainBeforeThreeDays(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [$owner, , $raffle] = $this->companyWithRaffle();
        $this->waiting($raffle, reportedAt: '2027-01-13 10:00:00');
        $this->remind();

        $this->travelTo(Carbon::parse('2027-01-18 11:59:00'));
        $this->assertSame(0, $this->remind());

        Notification::assertSentToTimes($owner, PaymentsAwaitingReview::class, 1);
    }

    public function testRemindsAgainEveryThreeDaysAsLongAsThePaymentWaits(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [$owner, , $raffle] = $this->companyWithRaffle();
        $this->waiting($raffle, reportedAt: '2027-01-13 10:00:00');
        $this->remind();

        $this->travelTo(Carbon::parse('2027-01-18 12:00:00'));
        $this->assertSame(1, $this->remind());

        $this->travelTo(Carbon::parse('2027-01-21 12:00:00'));
        $this->assertSame(1, $this->remind());

        Notification::assertSentToTimes($owner, PaymentsAwaitingReview::class, 3);
    }

    public function testStopsRemindingOnceThePaymentWasAnswered(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [,, $raffle] = $this->companyWithRaffle();
        $purchase = $this->waiting($raffle, reportedAt: '2027-01-13 10:00:00');
        $purchase->forceFill(['status' => 'paid'])->save();

        $this->assertSame(0, $this->remind());

        Notification::assertNothingSent();
    }

    public function testOnlyRemindsAboutPurchasesUnderReviewNotReservationsOrReleasedOnes(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [,, $raffle] = $this->companyWithRaffle();
        Purchase::factory()->for($raffle)->create(['created_at' => '2027-01-10 10:00:00']);
        Purchase::factory()->for($raffle)->create(['status' => 'released', 'reported_at' => '2027-01-10 10:00:00']);

        $this->assertSame(0, $this->remind());
    }

    public function testKeepsTheCompaniesApartAndNeverMixesTheirPayments(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [$ownerA, , $raffleA] = $this->companyWithRaffle();
        [$ownerB, , $raffleB] = $this->companyWithRaffle();
        $this->waiting($raffleA, reportedAt: '2027-01-13 10:00:00');
        $this->waiting($raffleB, reportedAt: '2027-01-15 11:00:00');

        $this->assertSame(1, $this->remind());

        Notification::assertSentTo($ownerA, PaymentsAwaitingReview::class);
        Notification::assertNotSentTo($ownerB, PaymentsAwaitingReview::class);
    }

    public function testDoesNothingWhenNothingWaits(): void
    {
        Notification::fake();

        $this->assertSame(0, $this->remind());

        Notification::assertNothingSent();
    }

    /**
     * Create a company with an owner, a collaborator and a raffle on sale.
     *
     * @return array{User, User, Raffle}
     */
    private function companyWithRaffle(): array
    {
        $company = Company::factory()->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;
        $collaborator = CompanyMember::factory()->for($company)->create()->user;

        return [$owner, $collaborator, Raffle::factory()->active()->for($company)->create()];
    }

    /**
     * Create a purchase under review that the buyer reported at the given moment.
     */
    private function waiting(Raffle $raffle, string $reportedAt): Purchase
    {
        return Purchase::factory()->underReview()->for($raffle)->create(['reported_at' => Carbon::parse($reportedAt)]);
    }

    /**
     * Send the reminders with the action under test.
     */
    private function remind(): int
    {
        return app(SendPaymentReviewRemindersAction::class)->handle();
    }

    public function testDoesNotRemindAnAccountThatIsSuspendedOrBlockedAndKeepsWhatWaits(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [,, $raffle] = $this->companyWithRaffle();
        $purchase = $this->waiting($raffle, reportedAt: '2027-01-13 12:00:00');
        Company::query()->whereKey($raffle->company_id)->update(['status' => 'suspended', 'status_reason' => 'Em análise.']);

        $this->assertSame(0, $this->remind());

        Notification::assertNothingSent();
        $this->assertNull($purchase->fresh()->last_reminder_at);
    }

    public function testRemindsTheAccountOnceItIsActiveAgain(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [,, $raffle] = $this->companyWithRaffle();
        $this->waiting($raffle, reportedAt: '2027-01-13 12:00:00');
        Company::query()->whereKey($raffle->company_id)->update(['status' => 'blocked', 'status_reason' => 'Fraude.']);
        $this->assertSame(0, $this->remind());

        Company::query()->whereKey($raffle->company_id)->update(['status' => 'active', 'status_reason' => null]);

        $this->assertSame(1, $this->remind());
    }
}
