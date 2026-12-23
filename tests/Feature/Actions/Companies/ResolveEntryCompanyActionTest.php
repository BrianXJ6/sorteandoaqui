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

    public function testOpensTheCompanyTheUserUsedLast(): void
    {
        $user = User::factory()->create();
        $first = CompanyMember::factory()->for($user)->create()->company;
        $second = CompanyMember::factory()->for($user)->create()->company;
        $user->forceFill(['last_company_id' => $second->id])->save();

        $this->assertTrue(app(ResolveEntryCompanyAction::class)->handle($user->fresh())->is($second));
        $this->assertFalse(app(ResolveEntryCompanyAction::class)->handle($user->fresh())->is($first));
    }

    public function testOpensTheFirstCompanyWhenNothingWasUsedYet(): void
    {
        $user = User::factory()->create();
        $first = CompanyMember::factory()->for($user)->create()->company;
        CompanyMember::factory()->for($user)->create();

        $this->assertTrue(app(ResolveEntryCompanyAction::class)->handle($user->fresh())->is($first));
    }

    public function testForgetsTheLastCompanyThatWasDeleted(): void
    {
        $user = User::factory()->create();
        $first = CompanyMember::factory()->for($user)->create()->company;
        $gone = CompanyMember::factory()->for($user)->create()->company;
        $user->forceFill(['last_company_id' => $gone->id])->save();

        $gone->delete();

        $this->assertNull($user->fresh()->last_company_id);
        $this->assertTrue(app(ResolveEntryCompanyAction::class)->handle($user->fresh())->is($first));
    }

    public function testPrefersACompanyThatCanOperateOverTheLastOneWhenItWasSuspended(): void
    {
        $user = User::factory()->create();
        $working = CompanyMember::factory()->for($user)->for(Company::factory())->create()->company;
        $suspended = CompanyMember::factory()->for($user)->for(Company::factory()->suspended())->create()->company;
        $user->forceFill(['last_company_id' => $suspended->id])->save();

        $this->assertTrue(app(ResolveEntryCompanyAction::class)->handle($user->fresh())->is($working));
    }

    public function testSkipsAFirstCompanyThatWasBlockedWhenThereIsNoLastOne(): void
    {
        $user = User::factory()->create();
        CompanyMember::factory()->for($user)->for(Company::factory()->blocked())->create();
        $working = CompanyMember::factory()->for($user)->for(Company::factory())->create()->company;

        $this->assertTrue(app(ResolveEntryCompanyAction::class)->handle($user)->is($working));
    }

    public function testWhenNoneCanOperateOpensTheLastOneSoThePersonSeesWhy(): void
    {
        $user = User::factory()->create();
        CompanyMember::factory()->for($user)->for(Company::factory()->suspended('Primeira.'))->create();
        $last = CompanyMember::factory()->for($user)->for(Company::factory()->blocked('Segunda.'))->create()->company;
        $user->forceFill(['last_company_id' => $last->id])->save();

        $this->assertTrue(app(ResolveEntryCompanyAction::class)->handle($user->fresh())->is($last));
    }

    public function testWhenNoneCanOperateAndNoneWasUsedOpensTheFirst(): void
    {
        $user = User::factory()->create();
        $first = CompanyMember::factory()->for($user)->for(Company::factory()->suspended())->create()->company;
        CompanyMember::factory()->for($user)->for(Company::factory()->blocked())->create();

        $this->assertTrue(app(ResolveEntryCompanyAction::class)->handle($user->fresh())->is($first));
    }
}
