<?php

namespace Tests\Feature\Models;

use App\Enums\Companies\CompanyRole;
use App\Enums\Companies\CompanyStatus;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use RefreshDatabase;

    public function testCreatesCompanyWithNameAndSlug(): void
    {
        Company::create(['name' => 'Padaria do Zé', 'slug' => 'padaria-do-ze']);

        $this->assertDatabaseHas('companies', [
            'name' => 'Padaria do Zé',
            'slug' => 'padaria-do-ze',
        ]);
    }

    public function testRejectsTwoCompaniesWithTheSameSlug(): void
    {
        Company::factory()->create(['slug' => 'padaria-do-ze']);

        $this->expectException(QueryException::class);

        Company::factory()->create(['slug' => 'padaria-do-ze']);
    }

    public function testListsTheMembersWithTheirRole(): void
    {
        $company = Company::factory()->create();
        $owner = User::factory()->create();
        $collaborator = User::factory()->create();
        CompanyMember::factory()->for($company)->for($owner)->owner()->create();
        CompanyMember::factory()->for($company)->for($collaborator)->create();

        $roles = $company->members()->get()
            ->mapWithKeys(fn (User $member) => [$member->id => $member->pivot->role])
            ->sortKeys()
            ->all();

        $this->assertSame([
            $owner->id => CompanyRole::Owner,
            $collaborator->id => CompanyRole::Collaborator,
        ], $roles);
    }

    public function testRecognizesTheOwnerButNotACollaboratorNorAStranger(): void
    {
        $company = Company::factory()->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;
        $collaborator = CompanyMember::factory()->for($company)->create()->user;
        $ownerOfAnother = CompanyMember::factory()->owner()->create()->user;

        $this->assertTrue($company->isOwnedBy($owner));
        $this->assertFalse($company->isOwnedBy($collaborator));
        $this->assertFalse($company->isOwnedBy($ownerOfAnother));
        $this->assertFalse($company->isOwnedBy(User::factory()->create()));
    }

    public function testHasTheMinimumProfileOnlyWithAReceivingAccount(): void
    {
        $company = Company::factory()->create();

        $this->assertFalse($company->hasMinimumProfile());

        ReceivingAccount::factory()->for($company)->default()->create();

        $this->assertTrue($company->hasMinimumProfile());
    }

    public function testDoesNotBorrowTheReceivingAccountOfAnotherCompanyForTheMinimumProfile(): void
    {
        ReceivingAccount::factory()->default()->create();

        $this->assertFalse(Company::factory()->create()->hasMinimumProfile());
    }

    public function testRecognizesAMemberWithAnyRoleButNotAStranger(): void
    {
        $company = Company::factory()->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;
        $collaborator = CompanyMember::factory()->for($company)->create()->user;

        $this->assertTrue($company->hasMember($owner));
        $this->assertTrue($company->hasMember($collaborator));
        $this->assertFalse($company->hasMember(CompanyMember::factory()->owner()->create()->user));
        $this->assertFalse($company->hasMember(User::factory()->create()));
    }

    public function testANewAccountStartsActive(): void
    {
        $company = Company::factory()->create()->fresh();

        $this->assertSame(CompanyStatus::Active, $company->status);
        $this->assertNull($company->status_reason);
        $this->assertTrue($company->canOperate());
    }

    public function testASuspendedOrBlockedAccountCannotOperate(): void
    {
        $suspended = Company::factory()->suspended('Em análise.')->create()->fresh();
        $blocked = Company::factory()->blocked('Fraude comprovada.')->create()->fresh();

        $this->assertSame(CompanyStatus::Suspended, $suspended->status);
        $this->assertSame('Em análise.', $suspended->status_reason);
        $this->assertFalse($suspended->canOperate());
        $this->assertSame(CompanyStatus::Blocked, $blocked->status);
        $this->assertSame('Fraude comprovada.', $blocked->status_reason);
        $this->assertFalse($blocked->canOperate());
    }

    public function testTheStatusCannotBeSetByMassAssignment(): void
    {
        $this->expectException(MassAssignmentException::class);

        Company::query()->create(['name' => 'Padaria', 'slug' => 'padaria', 'status' => CompanyStatus::Blocked]);
    }

    public function testReloadsTheLockedRecordWithItsCurrentStatus(): void
    {
        $company = Company::factory()->create();
        Company::query()->whereKey($company->id)->update(['status' => 'suspended']);

        $this->assertSame(CompanyStatus::Suspended, $company->reloadLocked()->status);
    }
}
