<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RememberCurrentCompanyTest extends TestCase
{
    use RefreshDatabase;

    public function testRemembersTheCompanyThatThePersonOpened(): void
    {
        $user = User::factory()->create();
        $company = CompanyMember::factory()->for($user)->create()->company;

        $this->actingAs($user)->get(route('company.dashboard', $company))->assertOk();

        $this->assertSame($company->id, $user->fresh()->last_company_id);
    }

    public function testRemembersTheOneOpenedLastWhenThePersonSwitches(): void
    {
        $user = User::factory()->create();
        $first = CompanyMember::factory()->for($user)->create()->company;
        $second = CompanyMember::factory()->for($user)->create()->company;

        $this->actingAs($user)->get(route('company.dashboard', $first));
        $this->actingAs($user)->get(route('company.dashboard', $second));

        $this->assertSame($second->id, $user->fresh()->last_company_id);
    }

    public function testRemembersWhateverScreenOfTheCompanyWasOpened(): void
    {
        $user = User::factory()->create();
        CompanyMember::factory()->for($user)->create();
        $company = CompanyMember::factory()->owner()->for($user)->create()->company;

        $this->actingAs($user)->get(route('company.profile.edit', $company))->assertOk();

        $this->assertSame($company->id, $user->fresh()->last_company_id);
    }

    public function testWritesNothingWhenItIsAlreadyTheOneRemembered(): void
    {
        $user = User::factory()->create();
        $company = CompanyMember::factory()->for($user)->create()->company;
        $this->actingAs($user)->get(route('company.dashboard', $company));
        $writes = 0;
        DB::listen(function ($query) use (&$writes): void {
            if (str_starts_with(strtolower($query->sql), 'update `users`')) {
                $writes++;
            }
        });

        $this->actingAs($user->fresh())->get(route('company.dashboard', $company))->assertOk();

        $this->assertSame(0, $writes);
    }

    public function testDoesNotRememberAnAccountThatCannotOperate(): void
    {
        $user = User::factory()->create();
        $working = CompanyMember::factory()->for($user)->for(Company::factory())->create()->company;
        $suspended = CompanyMember::factory()->for($user)->for(Company::factory()->suspended())->create()->company;
        $this->actingAs($user)->get(route('company.dashboard', $working));

        $this->actingAs($user)->get(route('company.dashboard', $suspended))->assertForbidden();

        $this->assertSame($working->id, $user->fresh()->last_company_id);
    }

    public function testDoesNotRememberACompanyThatThePersonDoesNotBelongTo(): void
    {
        $user = User::factory()->create();
        $other = Company::factory()->create();

        $this->actingAs($user)->get(route('company.dashboard', $other))->assertNotFound();

        $this->assertNull($user->fresh()->last_company_id);
    }

    public function testEachPersonHasTheirOwnLastCompany(): void
    {
        $company = Company::factory()->create();
        $ana = CompanyMember::factory()->for($company)->create()->user;
        $bia = CompanyMember::factory()->for($company)->create()->user;

        $this->actingAs($ana)->get(route('company.dashboard', $company));

        $this->assertSame($company->id, $ana->fresh()->last_company_id);
        $this->assertNull($bia->fresh()->last_company_id);
    }

    public function testSigningInOpensTheCompanyUsedLast(): void
    {
        $user = User::factory()->create();
        CompanyMember::factory()->for($user)->create();
        $second = CompanyMember::factory()->for($user)->create()->company;
        $this->actingAs($user)->get(route('company.dashboard', $second));

        $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('company.dashboard', $second));
    }
}
