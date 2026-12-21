<?php

namespace Tests\Feature\Raffles;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RafflePreviewControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testShowsADraftAsTheBuyerWillSeeItWithThePreviewNotice(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create(['prize_name' => 'Cesta de café']);

        $this->actingAs($user)
            ->get(route('company.raffles.preview', [$company, $raffle]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/public')
                ->where('preview', true)
                ->where('raffle.prize_name', 'Cesta de café')
                ->where('raffle.slug', $raffle->slug));
    }

    public function testShowsTheSameDataAsThePublicPage(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->active()->for($company)->create();

        $preview = $this->actingAs($user)->get(route('company.raffles.preview', [$company, $raffle]))->viewData('page')['props']['raffle'];
        $public = $this->get(route('raffles.public', $raffle->slug))->viewData('page')['props']['raffle'];

        $this->assertSame($public, $preview);
    }

    public function testAllowsACollaboratorToo(): void
    {
        $company = Company::factory()->create();
        $collaborator = CompanyMember::factory()->for($company)->create()->user;
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($collaborator)
            ->get(route('company.raffles.preview', [$company, $raffle]))
            ->assertOk();
    }

    public function testSendsTheOrganizerToTheNumbersWhenThereIsNothingToPreviewYet(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->firstStepOnly()->for($company)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.preview', [$company, $raffle]))
            ->assertRedirect(route('company.raffles.numbers.edit', [$company, $raffle]));
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $raffle = Raffle::factory()->create();

        $this->get(route('company.raffles.preview', [$raffle->company, $raffle]))->assertRedirect(route('login'));
    }

    public function testHidesTheDraftFromAUserWhoDoesNotBelongToTheCompany(): void
    {
        $raffle = Raffle::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('company.raffles.preview', [$raffle->company, $raffle]))
            ->assertNotFound();
    }

    public function testDoesNotReachThePreviewOfARaffleOfAnotherCompany(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $foreign = Raffle::factory()->create();

        $this->actingAs($user)->get(route('company.raffles.preview', [$company, $foreign]))->assertNotFound();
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
