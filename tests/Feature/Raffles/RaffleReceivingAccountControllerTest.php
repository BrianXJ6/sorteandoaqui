<?php

namespace Tests\Feature\Raffles;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RaffleReceivingAccountControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testChoosesAnotherAccountOfTheCompany(): void
    {
        [$user, $company] = $this->memberWithCompany();
        ReceivingAccount::factory()->for($company)->default()->create();
        $chosen = ReceivingAccount::factory()->for($company)->create();
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($user)
            ->patch(route('company.raffles.receiving-account.update', [$company, $raffle]), ['receiving_account_id' => $chosen->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame($chosen->id, $raffle->fresh()->receiving_account_id);
    }

    public function testRejectsAnAccountOfAnotherCompany(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create();
        $foreign = ReceivingAccount::factory()->default()->create();

        $this->actingAs($user)
            ->patch(route('company.raffles.receiving-account.update', [$company, $raffle]), ['receiving_account_id' => $foreign->id])
            ->assertSessionHasErrors('receiving_account_id');

        $this->assertNull($raffle->fresh()->receiving_account_id);
    }

    public function testRejectsAMissingOrUnknownAccount(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($user)
            ->patch(route('company.raffles.receiving-account.update', [$company, $raffle]), ['receiving_account_id' => ''])
            ->assertSessionHasErrors('receiving_account_id');

        $this->actingAs($user)
            ->patch(route('company.raffles.receiving-account.update', [$company, $raffle]), ['receiving_account_id' => 999_999])
            ->assertSessionHasErrors('receiving_account_id');
    }

    public function testShowsTheLockedAccountOfAPublishedRaffleAsAFormError(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $current = ReceivingAccount::factory()->for($company)->default()->create();
        $other = ReceivingAccount::factory()->for($company)->create();
        $raffle = Raffle::factory()->active()->for($company)->create(['receiving_account_id' => $current->id]);

        $this->actingAs($user)
            ->patch(route('company.raffles.receiving-account.update', [$company, $raffle]), ['receiving_account_id' => $other->id])
            ->assertSessionHasErrors(['receiving_account_id' => 'Este campo não pode mais ser alterado depois que o sorteio é publicado.']);

        $this->assertSame($current->id, $raffle->fresh()->receiving_account_id);
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $raffle = Raffle::factory()->create();

        $this->patch(route('company.raffles.receiving-account.update', [$raffle->company, $raffle]), ['receiving_account_id' => 1])
            ->assertRedirect(route('login'));
    }

    public function testHidesTheRaffleFromAUserWhoDoesNotBelongToTheCompany(): void
    {
        $account = ReceivingAccount::factory()->default()->create();
        $raffle = Raffle::factory()->for($account->company)->create();

        $this->actingAs(User::factory()->create())
            ->patch(route('company.raffles.receiving-account.update', [$account->company, $raffle]), ['receiving_account_id' => $account->id])
            ->assertNotFound();

        $this->assertNull($raffle->fresh()->receiving_account_id);
    }

    public function testDoesNotReachTheRaffleOfAnotherCompany(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $account = ReceivingAccount::factory()->for($company)->default()->create();
        $foreign = Raffle::factory()->create();

        $this->actingAs($user)
            ->patch(route('company.raffles.receiving-account.update', [$company, $foreign]), ['receiving_account_id' => $account->id])
            ->assertNotFound();

        $this->assertNull($foreign->fresh()->receiving_account_id);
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
