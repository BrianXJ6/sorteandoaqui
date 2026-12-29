<?php

namespace Tests\Feature\Actions\Companies;

use App\Actions\Companies\CreateCompanyAction;
use App\Enums\Companies\CompanyRole;
use App\Exceptions\Companies\TooManyCompanies;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateCompanyActionTest extends TestCase
{
    use RefreshDatabase;

    public function testCreatesTheCompanyWithTheNameAsTypedWithoutTheEdgeSpacesAndMakesThePersonItsOwner(): void
    {
        $user = User::factory()->create();

        $company = $this->create($user, '  Agência do Zé  ');

        $this->assertSame('Agência do Zé', $company->fresh()->name);
        $this->assertStringStartsWith('agencia-do-ze-', $company->slug);
        $this->assertTrue($company->isOwnedBy($user));
        $this->assertSame(1, $company->members()->count());
    }

    public function testTwoCompaniesWithTheSameNameGetDifferentAddresses(): void
    {
        $user = User::factory()->create();

        $first = $this->create($user, 'Mesma Agência');
        $second = $this->create($user, 'Mesma Agência');

        $this->assertNotSame($first->slug, $second->slug);
    }

    public function testANameWithNothingToMakeASlugFromStillWorks(): void
    {
        $company = $this->create(User::factory()->create(), '!!!');

        $this->assertStringStartsWith('company-', $company->slug);
    }

    public function testAPersonOwnsAtMostThreeCompanies(): void
    {
        $user = User::factory()->create();
        $this->create($user, 'Um');
        $this->create($user, 'Dois');
        $this->create($user, 'Três');

        try {
            $this->create($user, 'Quatro');
            $this->fail('A fourth company was created.');
        } catch (TooManyCompanies $exception) {
            $this->assertSame('name', $exception->field());
        }

        $this->assertSame(3, $user->companies()->count());
    }

    public function testBeingACollaboratorElsewhereDoesNotCountTowardsTheLimit(): void
    {
        $user = User::factory()->create();
        CompanyMember::factory()->count(4)->for($user)->create();
        $this->create($user, 'Um');
        $this->create($user, 'Dois');

        $company = $this->create($user, 'Três');

        $this->assertTrue($company->isOwnedBy($user));
    }

    public function testTheLimitIsPerPerson(): void
    {
        $busy = User::factory()->create();
        foreach (['A', 'B', 'C'] as $name) {
            $this->create($busy, $name);
        }

        $company = $this->create(User::factory()->create(), 'D');

        $this->assertNotNull($company->id);
    }

    public function testTheCompaniesOfOthersDoNotCountForThePerson(): void
    {
        $user = User::factory()->create();
        CompanyMember::factory()->owner()->count(3)->create();

        $this->assertNotNull($this->create($user, 'Minha')->id);
        $this->assertSame(CompanyRole::Owner, $user->companies()->first()->pivot->role);
        $this->assertGreaterThanOrEqual(4, Company::query()->count());
    }

    /**
     * Run the action under test.
     */
    private function create(User $user, string $name): Company
    {
        return app(CreateCompanyAction::class)->handle($user, $name);
    }
}
