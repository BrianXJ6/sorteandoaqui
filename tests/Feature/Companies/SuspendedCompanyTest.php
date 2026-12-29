<?php

namespace Tests\Feature\Companies;

use App\Enums\Companies\CompanyStatus;
use App\Http\Middleware\EnsureCompanyCanOperate;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMember;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\RafflePhoto;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SuspendedCompanyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The routes of the area that stay open to an account that cannot operate, because getting out of it must always be possible.
     */
    private const ALWAYS_OPEN = ['company.leave'];

    /**
     * Every route of the organizer's area that is closed to an account that cannot operate, by name and method.
     *
     * @return array<string, array{string, string}>
     */
    public static function organizerRoutes(): array
    {
        $routes = [
            'company.dashboard' => 'GET',
            'company.team.index' => 'GET',
            'company.team.invite' => 'POST',
            'company.team.revoke' => 'DELETE',
            'company.team.remove' => 'DELETE',
            'company.team.resend' => 'POST',
            'company.team.transfer' => 'POST',
            'company.profile.edit' => 'GET',
            'company.profile.update' => 'PATCH',
            'company.receiving-accounts.index' => 'GET',
            'company.receiving-accounts.store' => 'POST',
            'company.receiving-accounts.destroy' => 'DELETE',
            'company.receiving-accounts.default' => 'PATCH',
            'company.raffles.create' => 'GET',
            'company.raffles.store' => 'POST',
            'company.raffles.show' => 'GET',
            'company.raffles.details.edit' => 'GET',
            'company.raffles.details.update' => 'PATCH',
            'company.raffles.photos.store' => 'POST',
            'company.raffles.photos.destroy' => 'DELETE',
            'company.raffles.photos.move' => 'PATCH',
            'company.raffles.photos.cover' => 'PATCH',
            'company.raffles.numbers.edit' => 'GET',
            'company.raffles.numbers.update' => 'PATCH',
            'company.raffles.packages.edit' => 'GET',
            'company.raffles.packages.update' => 'PATCH',
            'company.raffles.prizes.edit' => 'GET',
            'company.raffles.prizes.update' => 'PATCH',
            'company.raffles.rules.edit' => 'GET',
            'company.raffles.rules.update' => 'PATCH',
            'company.raffles.receiving-account.update' => 'PATCH',
            'company.raffles.preview' => 'GET',
            'company.raffles.publish' => 'POST',
            'company.raffles.activation.show' => 'GET',
            'company.raffles.activation.store' => 'POST',
            'company.raffles.activation.verify' => 'POST',
            'company.raffles.result' => 'POST',
            'company.raffles.cancel' => 'POST',
            'company.raffles.sales' => 'GET',
            'company.raffles.sales.confirm' => 'POST',
            'company.raffles.sales.reject' => 'POST',
            'company.raffles.sales.release' => 'POST',
            'company.raffles.sales.refund' => 'POST',
        ];

        return array_map(fn (string $name, string $method): array => [$name, $method], array_keys($routes), $routes);
    }

    /**
     * @return array<string, array{CompanyStatus}>
     */
    public static function statusesThatCannotOperate(): array
    {
        return [
            'suspended' => [CompanyStatus::Suspended],
            'blocked' => [CompanyStatus::Blocked],
        ];
    }

    #[DataProvider('organizerRoutes')]
    public function testASuspendedAccountIsTurnedAwayFromEveryScreenOfTheOrganizer(string $name, string $method): void
    {
        [$user, $company] = $this->memberOf(Company::factory()->suspended('Denúncias de compradores.'));

        $response = $this->actingAs($user)->call($method, $this->url($name, $company));

        $response->assertForbidden()->assertInertia(fn (Assert $page) => $page
            ->component('companies/unavailable')
            ->where('company.name', $company->name)
            ->where('status.value', 'suspended')
            ->where('status.label', 'Suspensa')
            ->where('reason', 'Denúncias de compradores.'));
    }

    #[DataProvider('statusesThatCannotOperate')]
    public function testSaysWhichStatusAndWhyToWhoOwnsTheAccount(CompanyStatus $status): void
    {
        [$user, $company] = $this->memberOf(Company::factory()->state(['status' => $status, 'status_reason' => 'Fraude comprovada.']));

        $this->actingAs($user)
            ->get(route('company.dashboard', $company))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->where('status.value', $status->value)
                ->where('status.label', $status->label())
                ->where('reason', 'Fraude comprovada.'));
    }

    #[DataProvider('statusesThatCannotOperate')]
    public function testACollaboratorCanStillLeaveAnAccountThatCannotOperate(CompanyStatus $status): void
    {
        $company = Company::factory()->state(['status' => $status])->create();
        $collaborator = CompanyMember::factory()->for($company)->create();

        $this->actingAs($collaborator->user)
            ->delete(route('company.leave', $company))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertFalse($company->hasMember($collaborator->user));
    }

    public function testTheOwnerOfAnAccountThatCannotOperateStillCannotLeaveIt(): void
    {
        [$owner, $company] = $this->memberOf(Company::factory()->suspended());

        $this->actingAs($owner)->delete(route('company.leave', $company))->assertSessionHasErrors('company');

        $this->assertTrue($company->isOwnedBy($owner));
    }

    public function testOnlyACollaboratorIsOfferedTheWayOutOnTheUnavailablePage(): void
    {
        [$owner, $company] = $this->memberOf(Company::factory()->suspended());
        $collaborator = CompanyMember::factory()->for($company)->create()->user;

        $this->actingAs($owner)->get(route('company.dashboard', $company))
            ->assertInertia(fn (Assert $page) => $page->where('canLeave', false));
        $this->actingAs($collaborator)->get(route('company.dashboard', $company))
            ->assertInertia(fn (Assert $page) => $page->where('canLeave', true));
    }

    public function testChangesNothingWhenTheAccountIsSuspended(): void
    {
        [$user, $company] = $this->memberOf(Company::factory()->suspended());
        $name = $company->name;

        $this->actingAs($user)->patch(route('company.profile.update', $company), ['name' => 'Outro nome'])->assertForbidden();
        $this->actingAs($user)->post(route('company.raffles.store', $company), ['prize_name' => 'Cesta'])->assertForbidden();

        $this->assertSame($name, $company->fresh()->name);
        $this->assertSame(0, Raffle::query()->count());
    }

    public function testAnActiveAccountIsNotAffected(): void
    {
        [$user, $company] = $this->memberOf(Company::factory());

        $this->actingAs($user)
            ->get(route('company.dashboard', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard'));
    }

    public function testTheOtherAccountsOfTheSameUserKeepWorking(): void
    {
        [$user, $suspended] = $this->memberOf(Company::factory()->suspended());
        $active = CompanyMember::factory()->for($user)->create()->company;

        $this->actingAs($user)->get(route('company.dashboard', $suspended))->assertForbidden();
        $this->actingAs($user)->get(route('company.dashboard', $active))->assertOk();
    }

    public function testReactivatingTheAccountBringsTheScreensBack(): void
    {
        [$user, $company] = $this->memberOf(Company::factory()->suspended());
        $this->actingAs($user)->get(route('company.dashboard', $company))->assertForbidden();

        Company::query()->whereKey($company->id)->update(['status' => 'active', 'status_reason' => null]);

        $this->actingAs($user)->get(route('company.dashboard', $company))->assertOk();
    }

    public function testWhoDoesNotBelongToTheAccountStillGetsNotFoundAndLearnsNothingAboutItsStatus(): void
    {
        $company = Company::factory()->suspended('Segredo interno.')->create();

        $this->actingAs(User::factory()->create())
            ->get(route('company.dashboard', $company))
            ->assertNotFound();
    }

    public function testAGuestStillGoesToTheLogin(): void
    {
        $company = Company::factory()->suspended()->create();

        $this->get(route('company.dashboard', $company))->assertRedirect(route('login'));
    }

    public function testNoRouteOfTheOrganizersAreaIsLeftOutsideTheProtection(): void
    {
        $unprotected = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_contains($route->uri(), 'empresas/{company}'))
            ->reject(fn ($route): bool => in_array($route->getName(), self::ALWAYS_OPEN, true))
            ->reject(fn ($route): bool => in_array(EnsureCompanyCanOperate::class, $route->gatherMiddleware(), true))
            ->map(fn ($route): string => $route->uri())
            ->values()
            ->all();

        $this->assertSame([], $unprotected, 'These routes of the organizer\'s area do not check the status of the account.');
    }

    public function testTheListOfRoutesTestedHereCoversEveryRouteOfTheArea(): void
    {
        $tested = [...array_column(self::organizerRoutes(), 0), ...self::ALWAYS_OPEN];
        $existing = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_contains($route->uri(), 'empresas/{company}'))
            ->map(fn ($route): string => (string) $route->getName())
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing($existing, $tested);
    }

    /**
     * Create a member of the company that the factory builds, returning the user and the company.
     *
     * @param \Database\Factories\CompanyFactory $factory
     *
     * @return array{User, Company}
     */
    private function memberOf($factory): array
    {
        $member = CompanyMember::factory()->for($factory)->owner()->create();

        return [$member->user, $member->company];
    }

    /**
     * Get the address of a route of the organizer's area for the company, with a raffle, a purchase and an account of it.
     */
    private function url(string $name, Company $company): string
    {
        $raffle = Raffle::factory()->active()->for($company)->create();

        return route($name, [
            'company' => $company,
            'raffle' => $raffle,
            'purchase' => Purchase::factory()->for($raffle)->create(),
            'receivingAccount' => ReceivingAccount::factory()->for($company)->create(),
            'photo' => RafflePhoto::factory()->for($raffle)->create(),
            'invitation' => CompanyInvitation::factory()->for($company)->create(),
            'member' => CompanyMember::factory()->for($company)->create()->user,
        ]);
    }
}
