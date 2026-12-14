<?php

namespace Tests\Feature\Auth;

use App\Actions\Companies\CreatePersonalCompanyAction;
use App\Enums\Companies\CompanyRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use RuntimeException;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    public function testRegistrationScreenCanBeRendered()
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function testNewUsersCanRegister()
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function testRegisteringCreatesAPersonalCompanyOwnedByTheNewUser()
    {
        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $company = User::firstWhere('email', 'test@example.com')->companies()->sole();

        $this->assertSame('Test User', $company->name);
        $this->assertSame(CompanyRole::Owner, $company->pivot->role);
    }

    public function testRegisteringRollsBackTheUserWhenTheCompanyCannotBeCreated()
    {
        $this->mock(CreatePersonalCompanyAction::class)
            ->shouldReceive('handle')
            ->andThrow(new RuntimeException('The company could not be created.'));

        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertServerError();

        $this->assertDatabaseCount('users', 0);
    }
}
