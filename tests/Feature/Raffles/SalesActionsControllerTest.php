<?php

namespace Tests\Feature\Raffles;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Tickets\PaymentConfirmed;
use App\Notifications\Tickets\PaymentNotFound;
use App\Notifications\Tickets\PurchaseRefunded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SalesActionsControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function endpoints(): array
    {
        return [
            'confirm the payment' => ['confirm'],
            'say that it was not found' => ['reject'],
            'release the reservation' => ['release'],
            'record the refund' => ['refund'],
        ];
    }

    public function testConfirmsAPaymentAndTellsTheBuyer(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->underReview()->for($raffle)->create();

        $this->actingAs($user)
            ->from('/vendas')
            ->post(route('company.raffles.sales.confirm', [$company, $raffle, $purchase]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/vendas');

        $this->assertSame(PurchaseStatus::Paid, $purchase->fresh()->status);
        Notification::assertSentOnDemandTimes(PaymentConfirmed::class, 1);
    }

    public function testConfirmsAReservationThatTheBuyerNeverReported(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->for($raffle)->create();

        $this->actingAs($user)->post(route('company.raffles.sales.confirm', [$company, $raffle, $purchase]))->assertSessionHasNoErrors();

        $this->assertSame(PurchaseStatus::Paid, $purchase->fresh()->status);
    }

    public function testGivesTheRandomNumbersOfQuotasWhenThePaymentIsConfirmed(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle(RaffleModality::RandomQuotas);
        $purchase = Purchase::factory()->underReview()->for($raffle)->create(['quantity' => 4]);

        $this->actingAs($user)->post(route('company.raffles.sales.confirm', [$company, $raffle, $purchase]));

        $this->assertSame(4, $purchase->tickets()->count());
    }

    public function testSaysThatThePaymentWasNotFoundReleasingTheNumbersAndTellingTheBuyer(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->underReview()->for($raffle)->create();
        Ticket::factory()->for($purchase)->create(['number' => 3]);

        $this->actingAs($user)
            ->post(route('company.raffles.sales.reject', [$company, $raffle, $purchase]))
            ->assertSessionHasNoErrors();

        $this->assertSame(PurchaseStatus::Released, $purchase->fresh()->status);
        $this->assertSame(0, $raffle->tickets()->count());
        Notification::assertSentOnDemandTimes(PaymentNotFound::class, 1);
    }

    public function testReleasesAReservationWithoutTellingTheBuyer(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->for($raffle)->create();
        Ticket::factory()->for($purchase)->create(['number' => 3]);

        $this->actingAs($user)
            ->post(route('company.raffles.sales.release', [$company, $raffle, $purchase]))
            ->assertSessionHasNoErrors();

        $this->assertSame(PurchaseStatus::Released, $purchase->fresh()->status);
        $this->assertSame(0, $raffle->tickets()->count());
        Notification::assertNothingSent();
    }

    public function testExplainsThatAPurchaseUnderReviewCannotBeReleasedWithTheReleaseButton(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->underReview()->for($raffle)->create();

        $this->actingAs($user)
            ->post(route('company.raffles.sales.release', [$company, $raffle, $purchase]))
            ->assertSessionHasErrors('purchase');

        $this->assertSame(PurchaseStatus::UnderReview, $purchase->fresh()->status);
    }

    public function testExplainsThatAReservationTheBuyerDidNotReportCannotBeAnswered(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->for($raffle)->create();

        $this->actingAs($user)
            ->post(route('company.raffles.sales.reject', [$company, $raffle, $purchase]))
            ->assertSessionHasErrors('purchase');

        $this->assertSame(PurchaseStatus::Reserved, $purchase->fresh()->status);
    }

    public function testAllowsACollaboratorToo(): void
    {
        Notification::fake();
        $company = Company::factory()->create();
        $collaborator = CompanyMember::factory()->for($company)->create()->user;
        $raffle = Raffle::factory()->active()->for($company)->create();
        $purchase = Purchase::factory()->underReview()->for($raffle)->create();

        $this->actingAs($collaborator)
            ->post(route('company.raffles.sales.confirm', [$company, $raffle, $purchase]))
            ->assertSessionHasNoErrors();

        $this->assertSame(PurchaseStatus::Paid, $purchase->fresh()->status);
    }

    #[DataProvider('endpoints')]
    public function testSendsAGuestToTheLogin(string $endpoint): void
    {
        [, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->underReview()->for($raffle)->create();

        $this->post($this->url($endpoint, $company, $raffle, $purchase))->assertRedirect(route('login'));

        $this->assertSame(PurchaseStatus::UnderReview, $purchase->fresh()->status);
    }

    public function testRecordsTheRefundOfAPaidPurchase(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->paid()->for($raffle)->create();
        Ticket::factory()->for($purchase)->create(['number' => 3]);

        $this->actingAs($user)
            ->from('/vendas')
            ->post(route('company.raffles.sales.refund', [$company, $raffle, $purchase]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/vendas');

        $this->assertSame(PurchaseStatus::Refunded, $purchase->fresh()->status);
        $this->assertSame(0, $raffle->tickets()->count());
        Notification::assertSentOnDemandTimes(PurchaseRefunded::class, 1);
    }

    public function testExplainsThatAPurchaseThatIsNotPaidCannotBeRefunded(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->underReview()->for($raffle)->create();

        $this->actingAs($user)
            ->post(route('company.raffles.sales.refund', [$company, $raffle, $purchase]))
            ->assertSessionHasErrors('purchase');

        $this->assertSame(PurchaseStatus::UnderReview, $purchase->fresh()->status);
        Notification::assertNothingSent();
    }

    public function testTheOtherActionsRefuseAPurchaseThatWasRefunded(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->refunded()->for($raffle)->create();

        foreach (['confirm', 'reject', 'release'] as $endpoint) {
            $this->actingAs($user)
                ->post($this->url($endpoint, $company, $raffle, $purchase))
                ->assertSessionHasErrors(['purchase' => 'O estorno desta compra já foi registrado.']);
        }

        $this->assertSame(PurchaseStatus::Refunded, $purchase->fresh()->status);
        Notification::assertNothingSent();
    }

    #[DataProvider('endpoints')]
    public function testHidesTheCompanyFromAUserWhoDoesNotBelongToIt(string $endpoint): void
    {
        [, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->underReview()->for($raffle)->create();

        $this->actingAs(User::factory()->create())->post($this->url($endpoint, $company, $raffle, $purchase))->assertNotFound();

        $this->assertSame(PurchaseStatus::UnderReview, $purchase->fresh()->status);
    }

    #[DataProvider('endpoints')]
    public function testDoesNotReachAPurchaseOfAnotherRaffleOfTheSameCompany(string $endpoint): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();
        $other = Raffle::factory()->active()->for($company)->create();
        $purchase = Purchase::factory()->underReview()->for($other)->create();

        $this->actingAs($user)->post($this->url($endpoint, $company, $raffle, $purchase))->assertNotFound();

        $this->assertSame(PurchaseStatus::UnderReview, $purchase->fresh()->status);
    }

    #[DataProvider('endpoints')]
    public function testDoesNotReachARaffleOfAnotherCompany(string $endpoint): void
    {
        [$user, $company] = $this->setUpRaffle();
        $foreign = Raffle::factory()->active()->create();
        $purchase = Purchase::factory()->underReview()->for($foreign)->create();

        $this->actingAs($user)->post($this->url($endpoint, $company, $foreign, $purchase))->assertNotFound();

        $this->assertSame(PurchaseStatus::UnderReview, $purchase->fresh()->status);
    }

    /**
     * Get the address of an endpoint for a purchase of a raffle of a company.
     */
    private function url(string $endpoint, Company $company, Raffle $raffle, Purchase $purchase): string
    {
        return route('company.raffles.sales.'.$endpoint, [$company, $raffle, $purchase]);
    }

    /**
     * Create a member of a company with a raffle on sale of the given modality.
     *
     * @return array{User, Company, Raffle}
     */
    private function setUpRaffle(RaffleModality $modality = RaffleModality::FixedNumbers): array
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->active()->for($member->company)->create([
            'modality' => $modality,
            'total_numbers' => 10,
            'max_simultaneous_reservations' => 10,
        ]);

        return [$member->user, $member->company, $raffle];
    }
}
