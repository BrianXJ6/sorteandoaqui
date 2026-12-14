<?php

namespace Tests\Feature\Models;

use App\Enums\Companies\CompanyRole;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyMemberTest extends TestCase
{
    use RefreshDatabase;

    public function testCastsTheStoredRoleToTheCompanyRoleEnum(): void
    {
        $member = CompanyMember::factory()->owner()->create();

        $this->assertSame(CompanyRole::Owner, $member->fresh()->role);
    }

    public function testRejectsTheSameUserTwiceInTheSameCompany(): void
    {
        $member = CompanyMember::factory()->create();

        $this->expectException(QueryException::class);

        CompanyMember::factory()->for($member->company)->for($member->user)->create();
    }

    public function testDeletesTheMembershipsWhenTheCompanyIsDeleted(): void
    {
        $member = CompanyMember::factory()->create();

        Company::findOrFail($member->company_id)->delete();

        $this->assertDatabaseMissing('company_members', ['id' => $member->id]);
    }

    public function testDeletesTheMembershipsWhenTheUserIsDeleted(): void
    {
        $member = CompanyMember::factory()->create();

        User::findOrFail($member->user_id)->delete();

        $this->assertDatabaseMissing('company_members', ['id' => $member->id]);
    }
}
