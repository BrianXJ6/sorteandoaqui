<?php

namespace Tests\Feature\Raffles;

use App\Enums\Raffles\RaffleStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\User;
use App\Notifications\Raffles\RaffleCancelled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CancelRaffleControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testTheOwnerCancelsTheRaffleAndGoesToItsSales(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        Purchase::factory()->paid()->for($raffle)->create();

        $this->actingAs($user)
            ->post(route('company.raffles.cancel', [$company, $raffle]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('company.raffles.sales', [$company, $raffle]));

        $this->assertSame(RaffleStatus::Cancelled, $raffle->fresh()->status);
        Notification::assertSentOnDemandTimes(RaffleCancelled::class, 1);
    }

    public function testACollaboratorCanCancelToo(): void
    {
        Notification::fake();
        $company = Company::factory()->create();
        $collaborator = CompanyMember::factory()->for($company)->create()->user;
        $raffle = Raffle::factory()->active()->for($company)->create();

        $this->actingAs($collaborator)
            ->post(route('company.raffles.cancel', [$company, $raffle]))
            ->assertSessionHasNoErrors();

        $this->assertSame(RaffleStatus::Cancelled, $raffle->fresh()->status);
    }

    public function testExplainsThatADraftCannotBeCancelled(): void
    {
        [$user, $company] = $this->setUpRaffle();
        $draft = Raffle::factory()->for($company)->create();

        $this->actingAs($user)
            ->post(route('company.raffles.cancel', [$company, $draft]))
            ->assertSessionHasErrors(['raffle' => 'Só um sorteio que está no ar pode ser cancelado: o rascunho ainda não foi publicado e o encerrado já tem o resultado declarado.']);

        $this->assertSame(RaffleStatus::Draft, $draft->fresh()->status);
    }

    public function testCancellingTwiceDoesNotWarnTheBuyersTwice(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        Purchase::factory()->paid()->for($raffle)->create();

        $this->actingAs($user)->post(route('company.raffles.cancel', [$company, $raffle]));
        $this->actingAs($user)->post(route('company.raffles.cancel', [$company, $raffle]))->assertSessionHasNoErrors();

        Notification::assertSentOnDemandTimes(RaffleCancelled::class, 1);
    }

    public function testSendsAGuestToTheLogin(): void
    {
        [, $company, $raffle] = $this->setUpRaffle();

        $this->post(route('company.raffles.cancel', [$company, $raffle]))->assertRedirect(route('login'));

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testHidesTheCompanyFromAUserWhoDoesNotBelongToIt(): void
    {
        [, $company, $raffle] = $this->setUpRaffle();

        $this->actingAs(User::factory()->create())
            ->post(route('company.raffles.cancel', [$company, $raffle]))
            ->assertNotFound();

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testDoesNotReachARaffleOfAnotherCompany(): void
    {
        [$user, $company] = $this->setUpRaffle();
        $foreign = Raffle::factory()->active()->create();

        $this->actingAs($user)->post(route('company.raffles.cancel', [$company, $foreign]))->assertNotFound();

        $this->assertSame(RaffleStatus::Active, $foreign->fresh()->status);
    }

    public function testTheReservedNumbersGoBackToTheGridAndThePaidOnesStay(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $reserved = Purchase::factory()->for($raffle)->create(['status' => PurchaseStatus::Reserved]);
        $paid = Purchase::factory()->paid()->for($raffle)->create();

        $this->actingAs($user)->post(route('company.raffles.cancel', [$company, $raffle]));

        $this->assertSame(PurchaseStatus::Released, $reserved->fresh()->status);
        $this->assertSame(PurchaseStatus::Paid, $paid->fresh()->status);
    }

    /**
     * Create a member of a company with a raffle on sale.
     *
     * @return array{User, Company, Raffle}
     */
    private function setUpRaffle(): array
    {
        $member = CompanyMember::factory()->owner()->create();
        $raffle = Raffle::factory()->active()->for($member->company)->create();

        return [$member->user, $member->company, $raffle];
    }
}
