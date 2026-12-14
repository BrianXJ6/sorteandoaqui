<?php

namespace Tests\Feature\Actions\Companies;

use App\Actions\Companies\ResolveEntryCompanyAction;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResolveEntryCompanyActionTest extends TestCase
{
    use RefreshDatabase;

    public function testReturnsTheFirstCompanyTheUserJoined(): void
    {
        $user = User::factory()->create();
        $firstCompany = Company::factory()->create();
        $laterCompany = Company::factory()->create();
        CompanyMember::factory()->for($firstCompany)->for($user)->create();
        CompanyMember::factory()->for($laterCompany)->for($user)->create();

        $company = app(ResolveEntryCompanyAction::class)->handle($user);

        $this->assertTrue($company->is($firstCompany));
    }

    public function testCreatesAPersonalCompanyWhenTheUserHasNone(): void
    {
        $user = User::factory()->create(['name' => 'Maria Silva']);

        $company = app(ResolveEntryCompanyAction::class)->handle($user);

        $this->assertSame('Maria Silva', $company->name);
        $this->assertSame(1, $user->companies()->count());
    }
}
