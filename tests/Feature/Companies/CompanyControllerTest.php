<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompanyControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testShowsTheFormWithTheLimit(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('companies.create'))
            ->assertInertia(fn (Assert $page) => $page->component('companies/create')->where('limit', 3));
    }

    public function testCreatesTheCompanyAndOpensItsPanel(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('companies.store'), ['name' => 'Agência do Zé']);

        $company = Company::query()->where('name', 'Agência do Zé')->firstOrFail();
        $response->assertSessionHasNoErrors()->assertRedirect(route('company.dashboard', $company));
        $this->assertTrue($company->isOwnedBy($user));
        $this->actingAs($user)->get(route('company.dashboard', $company))->assertOk();
    }

    public function testTheNewCompanyAppearsInTheSelectorOfTheCompaniesOfThePerson(): void
    {
        $user = User::factory()->create();
        CompanyMember::factory()->owner()->for($user)->create();

        $this->actingAs($user)->post(route('companies.store'), ['name' => 'Segunda']);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect();
        $this->assertSame(2, $user->companies()->count());
    }

    public function testRefusesAMissingOrTooLongName(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('companies.store'), [])->assertSessionHasErrors('name');
        $this->actingAs($user)->post(route('companies.store'), ['name' => ''])->assertSessionHasErrors('name');
        $this->actingAs($user)->post(route('companies.store'), ['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');
        $this->actingAs($user)->post(route('companies.store'), ['name' => str_repeat('a', 100)])->assertSessionHasNoErrors();
    }

    public function testExplainsWhenThePersonAlreadyOwnsTheMaximum(): void
    {
        $user = User::factory()->create();
        CompanyMember::factory()->owner()->count(3)->for($user)->create();

        $this->actingAs($user)
            ->post(route('companies.store'), ['name' => 'Quarta'])
            ->assertSessionHasErrors(['name' => 'Você já é dono de 3 empresas, que é o máximo.']);

        $this->assertSame(3, $user->companies()->count());
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $this->get(route('companies.create'))->assertRedirect(route('login'));
        $this->post(route('companies.store'), ['name' => 'X'])->assertRedirect(route('login'));
    }

    public function testTheAddressOfTheFormIsNotTakenForTheAddressOfACompany(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/empresas/nova')->assertOk();
    }
}
