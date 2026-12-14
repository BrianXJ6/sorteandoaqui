<?php

namespace Tests\Feature\Models;

use App\Enums\Companies\CompanyRole;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    public function testListsTheCompaniesWithTheUsersRoleInEach(): void
    {
        $user = User::factory()->create();
        $ownedCompany = Company::factory()->create();
        $otherCompany = Company::factory()->create();
        CompanyMember::factory()->for($ownedCompany)->for($user)->owner()->create();
        CompanyMember::factory()->for($otherCompany)->for($user)->create();

        $roles = $user->companies()->get()
            ->mapWithKeys(fn (Company $company) => [$company->id => $company->pivot->role])
            ->sortKeys()
            ->all();

        $this->assertSame([
            $ownedCompany->id => CompanyRole::Owner,
            $otherCompany->id => CompanyRole::Collaborator,
        ], $roles);
    }
}
