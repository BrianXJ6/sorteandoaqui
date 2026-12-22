<?php

namespace Tests\Feature\Companies;

use App\Enums\Companies\CompanyRole;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompanyDashboardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{CompanyRole}>
     */
    public static function roles(): array
    {
        $cases = [];

        foreach (CompanyRole::cases() as $role) {
            $cases[$role->value] = [$role];
        }

        return $cases;
    }

    public function testRedirectsGuestsToTheLoginPage(): void
    {
        $company = Company::factory()->create();

        $this->get(route('company.dashboard', $company))->assertRedirect(route('login'));
    }

    public function testRedirectsUsersWithAnUnverifiedEmailToTheVerificationNotice(): void
    {
        $user = User::factory()->unverified()->create();
        $company = Company::factory()->create();
        CompanyMember::factory()->for($company)->for($user)->owner()->create();

        $this->actingAs($user)
            ->get(route('company.dashboard', $company))
            ->assertRedirect(route('verification.notice'));
    }

    #[DataProvider('roles')]
    public function testRendersTheDashboardForAMemberWithAnyRole(CompanyRole $role): void
    {
        $user = User::factory()->create();
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);
        CompanyMember::factory()->for($company)->for($user)->create(['role' => $role]);

        $this->actingAs($user)
            ->get(route('company.dashboard', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('company.name', 'Padaria do Zé')
                ->where('company.slug', $company->slug));
    }

    public function testListsNoRafflesForACompanyThatHasNone(): void
    {
        $member = CompanyMember::factory()->owner()->create();

        $this->actingAs($member->user)
            ->get(route('company.dashboard', $member->company))
            ->assertInertia(fn (Assert $page) => $page->has('raffles', 0));
    }

    public function testListsTheRafflesOfTheCompanyNewestFirstWithTheirStatus(): void
    {
        $member = CompanyMember::factory()->create();
        $company = $member->company;
        $older = Raffle::factory()->active()->for($company)->create(['prize_name' => 'Cesta']);
        $newer = Raffle::factory()->firstStepOnly()->for($company)->create(['prize_name' => 'Carro']);
        Raffle::factory()->create(['prize_name' => 'De outra empresa']);

        $this->actingAs($member->user)
            ->get(route('company.dashboard', $company))
            ->assertInertia(fn (Assert $page) => $page
                ->has('raffles', 2)
                ->where('raffles.0.id', $newer->id)
                ->where('raffles.0.status_label', 'Rascunho')
                ->where('raffles.0.tier_label', null)
                ->where('raffles.1.id', $older->id)
                ->where('raffles.1.status_label', 'No ar')
                ->where('raffles.1.tier_label', 'Grátis'));
    }

    public function testCountsThePaymentsToCheckOfEachRaffle(): void
    {
        $member = CompanyMember::factory()->create();
        $company = $member->company;
        $busy = Raffle::factory()->active()->for($company)->create();
        $quiet = Raffle::factory()->active()->for($company)->create();
        Purchase::factory()->underReview()->count(2)->for($busy)->create();
        Purchase::factory()->for($busy)->create();
        Purchase::factory()->paid()->for($busy)->create();
        Purchase::factory()->underReview()->create();

        $this->actingAs($member->user)
            ->get(route('company.dashboard', $company))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffles.1.id', $busy->id)
                ->where('raffles.1.to_check', 2)
                ->where('raffles.1.has_sales', true)
                ->where('raffles.0.id', $quiet->id)
                ->where('raffles.0.to_check', 0));
    }

    public function testDoesNotOfferTheSalesOfARaffleThatIsStillADraft(): void
    {
        $member = CompanyMember::factory()->create();
        Raffle::factory()->for($member->company)->create();

        $this->actingAs($member->user)
            ->get(route('company.dashboard', $member->company))
            ->assertInertia(fn (Assert $page) => $page->where('raffles.0.has_sales', false));
    }

    public function testOnlyTheOwnerIsToldToManageTheCompany(): void
    {
        $company = Company::factory()->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;
        $collaborator = CompanyMember::factory()->for($company)->create()->user;

        $this->actingAs($owner)->get(route('company.dashboard', $company))
            ->assertInertia(fn (Assert $page) => $page->where('canManage', true));

        $this->actingAs($collaborator)->get(route('company.dashboard', $company))
            ->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    }

    public function testTellsWhetherTheProfileIsComplete(): void
    {
        $member = CompanyMember::factory()->owner()->create();
        $company = $member->company;

        $this->actingAs($member->user)->get(route('company.dashboard', $company))
            ->assertInertia(fn (Assert $page) => $page->where('profileComplete', false));

        ReceivingAccount::factory()->for($company)->default()->create();

        $this->actingAs($member->user)->get(route('company.dashboard', $company))
            ->assertInertia(fn (Assert $page) => $page->where('profileComplete', true));
    }

    public function testReturnsNotFoundForACompanyTheUserDoesNotBelongTo(): void
    {
        $user = User::factory()->create();
        $company = Company::factory()->create();
        CompanyMember::factory()->for($company)->owner()->create();

        $this->actingAs($user)
            ->get(route('company.dashboard', $company))
            ->assertNotFound();
    }

    public function testKeepsTheSalesOfAClosedRaffleAndSaysItIsClosed(): void
    {
        $member = CompanyMember::factory()->create();
        Raffle::factory()->closed()->for($member->company)->create();

        $this->actingAs($member->user)
            ->get(route('company.dashboard', $member->company))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffles.0.has_sales', true)
                ->where('raffles.0.status_label', 'Encerrado'));
    }
}
