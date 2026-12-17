<?php

namespace Tests\Feature\Raffles;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublishRaffleControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testPublishesTheRaffleAndBackToItsReview(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $account = ReceivingAccount::factory()->for($company)->default()->create();
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($user)
            ->post(route('company.raffles.publish', [$company, $raffle]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('company.raffles.show', [$company, $raffle]));

        $fresh = $raffle->fresh();
        $this->assertSame(RaffleStatus::Active, $fresh->status);
        $this->assertNotNull($fresh->published_at);
        $this->assertSame($account->id, $fresh->receiving_account_id);
    }

    public function testAsksForAReceivingAccountWhenTheCompanyHasNone(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($user)
            ->post(route('company.raffles.publish', [$company, $raffle]))
            ->assertSessionHasErrors(['receiving_account_id' => 'Cadastre uma conta de recebimento antes de publicar um sorteio.']);

        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
    }

    public function testAsksForTheNumbersWhenTheSecondStepWasSkipped(): void
    {
        [$user, $company] = $this->memberWithCompany();
        ReceivingAccount::factory()->for($company)->default()->create();
        $raffle = Raffle::factory()->firstStepOnly()->for($company)->create();

        $this->actingAs($user)
            ->post(route('company.raffles.publish', [$company, $raffle]))
            ->assertSessionHasErrors('total_numbers');
    }

    public function testExplainsThatAPaidRaffleNeedsTheActivationFee(): void
    {
        [$user, $company] = $this->memberWithCompany();
        ReceivingAccount::factory()->for($company)->default()->create();
        $raffle = Raffle::factory()->for($company)->create([
            'modality' => RaffleModality::RandomQuotas,
            'total_numbers' => 200,
            'number_price_cents' => 200,
            'tier' => RaffleTier::Basic,
        ]);

        $this->actingAs($user)
            ->post(route('company.raffles.publish', [$company, $raffle]))
            ->assertSessionHasErrors('raffle');

        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
    }

    public function testExplainsThatOnlyOneFreeRaffleCanBePublishedAtATime(): void
    {
        [$user, $company] = $this->memberWithCompany();
        ReceivingAccount::factory()->for($company)->default()->create();
        Raffle::factory()->active()->for($company)->create(['published_at' => now()->subMonths(2)]);
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($user)
            ->post(route('company.raffles.publish', [$company, $raffle]))
            ->assertSessionHasErrors(['raffle' => 'Você já tem um sorteio grátis no ar. Só é possível ter um por vez.']);
    }

    public function testExplainsThatARaffleCannotBePublishedTwice(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->active()->for($company)->create();

        $this->actingAs($user)
            ->post(route('company.raffles.publish', [$company, $raffle]))
            ->assertSessionHasErrors(['raffle' => 'Este sorteio já foi publicado.']);
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $raffle = Raffle::factory()->create();

        $this->post(route('company.raffles.publish', [$raffle->company, $raffle]))->assertRedirect(route('login'));
    }

    public function testHidesTheRaffleFromAUserWhoDoesNotBelongToTheCompany(): void
    {
        $account = ReceivingAccount::factory()->default()->create();
        $raffle = Raffle::factory()->for($account->company)->create();

        $this->actingAs(User::factory()->create())
            ->post(route('company.raffles.publish', [$account->company, $raffle]))
            ->assertNotFound();

        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
    }

    public function testDoesNotReachTheRaffleOfAnotherCompany(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $foreign = Raffle::factory()->create();

        $this->actingAs($user)->post(route('company.raffles.publish', [$company, $foreign]))->assertNotFound();

        $this->assertSame(RaffleStatus::Draft, $foreign->fresh()->status);
    }

    /**
     * Create a collaborator of a new company, who can manage its raffles like an owner.
     *
     * @return array{User, Company}
     */
    private function memberWithCompany(): array
    {
        $member = CompanyMember::factory()->create();

        return [$member->user, $member->company];
    }
}
