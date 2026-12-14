<?php

namespace Tests\Feature\Models;

use App\Enums\Companies\CompanyRole;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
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
}
