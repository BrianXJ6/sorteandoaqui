<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function testGuestsAreRedirectedToTheLoginPage()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function testAuthenticatedUsersAreRedirectedToTheirCompanyDashboard()
    {
        $user = User::factory()->create();
        $company = Company::factory()->create();
        CompanyMember::factory()->for($company)->for($user)->owner()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('company.dashboard', $company));
    }
}
