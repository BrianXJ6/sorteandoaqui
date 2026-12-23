<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompanySwitcherTest extends TestCase
{
    use RefreshDatabase;

    public function testAGuestGetsNoAccountsAndNoCurrentOne(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $this->get(route('raffles.public', $raffle->slug))
            ->assertInertia(fn (Assert $page) => $page->where('myCompanies', [])->where('currentCompany', null));
    }

    public function testListsTheAccountsOfThePersonInTheOrderTheyJoinedAndMarksTheCurrentOne(): void
    {
        $user = User::factory()->create();
        CompanyMember::factory()->for($user)->for(Company::factory()->state(['name' => 'Padaria do Zé', 'slug' => 'padaria-do-ze']))->create();
        $second = CompanyMember::factory()->for($user)->for(Company::factory()->state(['name' => 'Loja da Ana', 'slug' => 'loja-da-ana']))->create()->company;

        $this->actingAs($user)
            ->get(route('company.dashboard', $second))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('myCompanies', 2)
                ->where('myCompanies.0.name', 'Padaria do Zé')
                ->where('myCompanies.0.can_operate', true)
                ->where('myCompanies.1.slug', 'loja-da-ana')
                ->where('currentCompany', 'loja-da-ana'));
    }

    public function testMarksAnAccountThatCannotOperateWithItsStatusAndReason(): void
    {
        $user = User::factory()->create();
        $working = CompanyMember::factory()->for($user)->for(Company::factory())->create()->company;
        CompanyMember::factory()->for($user)->for(Company::factory()->suspended('Em análise.'))->create();
        CompanyMember::factory()->for($user)->for(Company::factory()->blocked('Fraude comprovada.'))->create();

        $this->actingAs($user)
            ->get(route('company.dashboard', $working))
            ->assertInertia(fn (Assert $page) => $page
                ->where('myCompanies.1.can_operate', false)
                ->where('myCompanies.1.status', 'suspended')
                ->where('myCompanies.1.status_label', 'Suspensa')
                ->where('myCompanies.1.status_reason', 'Em análise.')
                ->where('myCompanies.2.status', 'blocked')
                ->where('myCompanies.2.status_reason', 'Fraude comprovada.'));
    }

    public function testOnlyTheAccountsOfThePersonAppear(): void
    {
        $user = User::factory()->create();
        $mine = CompanyMember::factory()->for($user)->create()->company;
        CompanyMember::factory()->create();

        $this->actingAs($user)
            ->get(route('company.dashboard', $mine))
            ->assertInertia(fn (Assert $page) => $page->has('myCompanies', 1)->where('myCompanies.0.slug', $mine->slug));
    }

    public function testThereIsNoCurrentAccountOutsideTheAreaOfAnAccount(): void
    {
        $user = User::factory()->create();
        CompanyMember::factory()->for($user)->create();

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('currentCompany', null)->has('myCompanies', 1));
    }

    public function testThePageThatTurnsAnAccountAwayStillOffersTheOthersToSwitchTo(): void
    {
        $user = User::factory()->create();
        $suspended = CompanyMember::factory()->for($user)->for(Company::factory()->suspended('Em análise.'))->create()->company;
        $working = CompanyMember::factory()->for($user)->for(Company::factory())->create()->company;

        $this->actingAs($user)
            ->get(route('company.dashboard', $suspended))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/unavailable')
                ->has('myCompanies', 2)
                ->where('myCompanies.0.can_operate', false)
                ->where('myCompanies.1.slug', $working->slug)
                ->where('myCompanies.1.can_operate', true)
                ->where('currentCompany', $suspended->slug));
    }

    public function testAPageWithItsOwnListOfCompaniesDoesNotReplaceTheSelector(): void
    {
        $admin = User::factory()->internal()->create();
        CompanyMember::factory()->for($admin)->create();
        Company::factory()->count(2)->create();

        $this->actingAs($admin)
            ->get(route('admin.companies.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('companies', 3)
                ->where('myCompanies.0.can_operate', true)
                ->has('myCompanies', 1));
    }
}
