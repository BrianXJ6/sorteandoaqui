<?php

namespace Tests\Feature\Admin;

use App\Enums\Users\InternalRole;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminCompaniesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{?InternalRole}>
     */
    public static function whoIsNotAdmin(): array
    {
        return [
            'a user with no role' => [null],
            'support' => [InternalRole::Support],
            'seller' => [InternalRole::Seller],
        ];
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $this->get(route('admin.companies.index'))->assertRedirect(route('login'));
    }

    #[DataProvider('whoIsNotAdmin')]
    public function testTheAreaDoesNotExistForWhoIsNotAdmin(?InternalRole $role): void
    {
        $user = $role === null ? User::factory()->create() : User::factory()->internal($role)->create();

        $this->actingAs($user)->get(route('admin.companies.index'))->assertNotFound();
    }

    public function testTheOwnerOfAnAccountDoesNotGetInEither(): void
    {
        $owner = CompanyMember::factory()->owner()->create()->user;

        $this->actingAs($owner)->get(route('admin.companies.index'))->assertNotFound();
    }

    public function testAnAdminSeesTheAccountsNewestFirstWithTheirOwnerAndStatus(): void
    {
        $first = CompanyMember::factory()->owner()->for(Company::factory()->state(['name' => 'Padaria do Zé']))->create();
        $first->user->update(['name' => 'José', 'email' => 'jose@example.com']);
        Raffle::factory()->count(2)->for($first->company)->create();
        CompanyMember::factory()->for($first->company)->create();
        $second = CompanyMember::factory()->owner()->for(Company::factory()->suspended('Em análise.')->state(['name' => 'Loja da Ana']))->create();

        $this->actingAs(User::factory()->internal()->create())
            ->get(route('admin.companies.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/companies')
                ->has('companies', 2)
                ->where('companies.0.name', 'Loja da Ana')
                ->where('companies.0.status', 'suspended')
                ->where('companies.0.status_label', 'Suspensa')
                ->where('companies.0.status_reason', 'Em análise.')
                ->where('companies.1.name', 'Padaria do Zé')
                ->where('companies.1.owner_name', 'José')
                ->where('companies.1.owner_email', 'jose@example.com')
                ->where('companies.1.raffles_count', 2)
                ->where('companies.1.status', 'active')
                ->has('statuses', 3));

        $this->assertNotNull($second->company->slug);
    }

    public function testFiltersByStatus(): void
    {
        Company::factory()->create(['name' => 'Ativa']);
        Company::factory()->suspended()->create(['name' => 'Suspensa']);
        Company::factory()->blocked()->create(['name' => 'Bloqueada']);

        $this->actingAs(User::factory()->internal()->create())
            ->get(route('admin.companies.index', ['status' => 'blocked']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('companies', 1)
                ->where('companies.0.name', 'Bloqueada')
                ->where('filter.status', 'blocked'));
    }

    public function testIgnoresAStatusThatDoesNotExist(): void
    {
        Company::factory()->count(2)->create();

        $this->actingAs(User::factory()->internal()->create())
            ->get(route('admin.companies.index', ['status' => 'banida']))
            ->assertInertia(fn (Assert $page) => $page->has('companies', 2)->where('filter.status', null));
    }

    public function testSearchesByNameSlugOrTheEmailOfAMember(): void
    {
        $target = CompanyMember::factory()->owner()->for(Company::factory()->state(['name' => 'Rifas do Beto', 'slug' => 'rifas-do-beto']))->create();
        $target->user->update(['email' => 'beto.silva@example.com']);
        $collaborator = CompanyMember::factory()->for($target->company)->create();
        $collaborator->user->update(['email' => 'colaboradora@example.com']);
        Company::factory()->create(['name' => 'Outra empresa']);
        $admin = User::factory()->internal()->create();

        foreach (['beto', 'RIFAS-DO', 'Beto.Silva@example.com', 'colaboradora@'] as $term) {
            $this->actingAs($admin)
                ->get(route('admin.companies.index', ['q' => $term]))
                ->assertInertia(fn (Assert $page) => $page->has('companies', 1)->where('companies.0.name', 'Rifas do Beto'));
        }
    }

    public function testASearchWithAPercentSignLooksForThePercentSign(): void
    {
        Company::factory()->create(['name' => 'Sorteio 100% garantido']);
        Company::factory()->create(['name' => 'Padaria']);

        $this->actingAs(User::factory()->internal()->create())
            ->get(route('admin.companies.index', ['q' => '%']))
            ->assertInertia(fn (Assert $page) => $page->has('companies', 1)->where('companies.0.name', 'Sorteio 100% garantido'));
    }

    public function testPaginatesTheList(): void
    {
        Company::factory()->count(26)->create();

        $this->actingAs(User::factory()->internal()->create())
            ->get(route('admin.companies.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('companies', 25)
                ->where('pagination.last_page', 2)
                ->where('pagination.current_page', 1));
    }
}
