<?php

namespace Tests\Feature\Raffles;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleTier;
use App\Models\ActivationCharge;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RaffleControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testShowsTheReviewWithEverythingThatWasFilledIn(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $account = ReceivingAccount::factory()->for($company)->default()->create(['name' => 'Nubank']);
        $raffle = Raffle::factory()->for($company)->create([
            'prize_name' => 'Cesta de café',
            'description' => 'Com 12 itens',
            'modality' => RaffleModality::RandomQuotas,
            'total_numbers' => 200,
            'number_price_cents' => 250,
            'tier' => RaffleTier::Basic,
            'receiving_account_id' => $account->id,
        ]);

        $this->actingAs($user)
            ->get(route('company.raffles.show', [$company, $raffle]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/show')
                ->where('raffle.prize_name', 'Cesta de café')
                ->where('raffle.number_price', '2,50')
                ->where('raffle.potential_revenue', '500,00')
                ->where('raffle.tier_label', 'Básica')
                ->where('raffle.modality_label', 'Cotas aleatórias (o sistema atribui os números)')
                ->where('raffle.is_draft', true)
                ->where('raffle.receiving_account_id', $account->id)
                ->has('accounts', 1));
    }

    public function testShowsTheDefaultAccountWhenTheDraftHasNoneChosen(): void
    {
        [$user, $company] = $this->memberWithCompany();
        ReceivingAccount::factory()->for($company)->create();
        $default = ReceivingAccount::factory()->for($company)->default()->create();
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.show', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffle.receiving_account_id', $default->id)
                ->has('accounts', 2)
                ->where('accounts.0.id', $default->id));
    }

    public function testGivesTheShareableLinkOnlyOnceTheRaffleIsPublished(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $draft = Raffle::factory()->for($company)->create();
        $published = Raffle::factory()->active()->for($company)->create(['slug' => 'cesta-de-cafe-k3x9ab']);

        $this->actingAs($user)->get(route('company.raffles.show', [$company, $draft]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.public_url', null)->where('raffle.can_preview', true));

        $this->actingAs($user)->get(route('company.raffles.show', [$company, $published]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.public_url', url('/sorteio/cesta-de-cafe-k3x9ab')));
    }

    public function testOnlyOffersThePreviewWhenThereIsSomethingToShow(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->firstStepOnly()->for($company)->create();

        $this->actingAs($user)->get(route('company.raffles.show', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.can_preview', false));
    }

    public function testShowsAPublishedRaffleAsNotADraftAnymore(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->active()->for($company)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.show', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.is_draft', false));
    }

    public function testShowsAnEmptyReviewWhenOnlyTheFirstStepIsDone(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->firstStepOnly()->for($company)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.show', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffle.number_price', null)
                ->where('raffle.potential_revenue', null)
                ->where('raffle.tier_label', null)
                ->where('raffle.modality_label', null));
    }

    public function testOnlyTheOwnerIsToldToManageTheAccounts(): void
    {
        $company = Company::factory()->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;
        $collaborator = CompanyMember::factory()->for($company)->create()->user;
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($owner)->get(route('company.raffles.show', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('canManageAccounts', true)->has('pixKeyTypes', 5));

        $this->actingAs($collaborator)->get(route('company.raffles.show', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('canManageAccounts', false));
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $raffle = Raffle::factory()->create();

        $this->get(route('company.raffles.show', [$raffle->company, $raffle]))->assertRedirect(route('login'));
    }

    public function testHidesTheRaffleFromAUserWhoDoesNotBelongToTheCompany(): void
    {
        $raffle = Raffle::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('company.raffles.show', [$raffle->company, $raffle]))
            ->assertNotFound();
    }

    public function testDoesNotReachTheRaffleOfAnotherCompany(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $foreign = Raffle::factory()->create();

        $this->actingAs($user)->get(route('company.raffles.show', [$company, $foreign]))->assertNotFound();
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

    public function testTellsTheReviewPageWhenTheRaffleWasClosed(): void
    {
        $member = CompanyMember::factory()->create();
        $closed = Raffle::factory()->closed()->for($member->company)->create();
        $active = Raffle::factory()->active()->for($member->company)->create();

        $this->actingAs($member->user)
            ->get(route('company.raffles.show', [$member->company, $closed]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.is_closed', true)->where('raffle.is_draft', false));
        $this->actingAs($member->user)
            ->get(route('company.raffles.show', [$member->company, $active]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.is_closed', false));
    }

    public function testTellsTheReviewPageWhenTheRaffleWasCancelled(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->cancelled()->for($member->company)->create();

        $this->actingAs($member->user)
            ->get(route('company.raffles.show', [$member->company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.is_cancelled', true)->where('raffle.is_draft', false));
    }

    public function testShowsTheActivationFeeOfAPaidDraftAndThatItWasNotPaidYet(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->for($member->company)->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);

        $this->actingAs($member->user)
            ->get(route('company.raffles.show', [$member->company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffle.activation_fee', '100,00')
                ->where('raffle.activation_fee_is_paid', false));
    }

    public function testSaysThatTheActivationFeeWasPaid(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->for($member->company)->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);
        ActivationCharge::factory()->paid()->for($raffle)->create(['amount_cents' => 10_000]);

        $this->actingAs($member->user)
            ->get(route('company.raffles.show', [$member->company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.activation_fee_is_paid', true));
    }

    public function testAFreeRaffleHasNoActivationFee(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->for($member->company)->create();

        $this->actingAs($member->user)
            ->get(route('company.raffles.show', [$member->company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.activation_fee', null));
    }
}
