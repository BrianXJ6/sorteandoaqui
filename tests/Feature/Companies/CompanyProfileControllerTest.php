<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompanyProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function endpoints(): array
    {
        return [
            'show' => ['edit'],
            'change' => ['update'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidNames(): array
    {
        return [
            'empty' => [''],
            'longer than 100 characters' => [str_repeat('a', 101)],
        ];
    }

    public function testShowsTheProfileToTheOwner(): void
    {
        $member = CompanyMember::factory()->owner()->create();

        $this->actingAs($member->user)
            ->get(route('company.profile.edit', $member->company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('company-profile/edit')
                ->where('company.name', $member->company->name)
                ->where('company.slug', $member->company->slug));
    }

    public function testChangesTheDisplayNameAndKeepsTheSlug(): void
    {
        $member = CompanyMember::factory()->owner()->create();
        $company = $member->company;
        $slug = $company->slug;

        $this->actingAs($member->user)
            ->patch(route('company.profile.update', $company), ['name' => 'Sorteios da Maria'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('Sorteios da Maria', $company->fresh()->name);
        $this->assertSame($slug, $company->fresh()->slug);
    }

    public function testIgnoresAttemptsToChangeTheSlug(): void
    {
        $member = CompanyMember::factory()->owner()->create();
        $slug = $member->company->slug;

        $this->actingAs($member->user)
            ->patch(route('company.profile.update', $member->company), ['name' => 'Novo nome', 'slug' => 'another-slug']);

        $this->assertSame($slug, $member->company->fresh()->slug);
    }

    #[DataProvider('invalidNames')]
    public function testRejectsAnInvalidName(string $name): void
    {
        $member = CompanyMember::factory()->owner()->create();
        $original = $member->company->name;

        $this->actingAs($member->user)
            ->patch(route('company.profile.update', $member->company), ['name' => $name])
            ->assertSessionHasErrors('name');

        $this->assertSame($original, $member->company->fresh()->name);
    }

    #[DataProvider('endpoints')]
    public function testSendsAGuestToTheLogin(string $endpoint): void
    {
        $this->sendRequest($endpoint, Company::factory()->create())->assertRedirect(route('login'));
    }

    #[DataProvider('endpoints')]
    public function testHidesTheCompanyFromAUserWhoDoesNotBelongToIt(string $endpoint): void
    {
        $company = Company::factory()->create();

        $this->sendRequest($endpoint, $company, User::factory()->create())->assertNotFound();
    }

    #[DataProvider('endpoints')]
    public function testForbidsACollaborator(string $endpoint): void
    {
        $member = CompanyMember::factory()->create();
        $original = $member->company->name;

        $this->sendRequest($endpoint, $member->company, $member->user)->assertForbidden();

        $this->assertSame($original, $member->company->fresh()->name);
    }

    /**
     * Call an endpoint as the given user, or as a guest when no user is given.
     */
    private function sendRequest(string $endpoint, Company $company, ?User $user = null): TestResponse
    {
        if ($user !== null) {
            $this->actingAs($user);
        }

        return match ($endpoint) {
            'edit' => $this->get(route('company.profile.edit', $company)),
            'update' => $this->patch(route('company.profile.update', $company), ['name' => 'Novo nome']),
        };
    }
}
