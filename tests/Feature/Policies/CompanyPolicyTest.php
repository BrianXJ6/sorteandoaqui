<?php

namespace Tests\Feature\Policies;

use App\Enums\Users\InternalRole;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CompanyPolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{InternalRole}>
     */
    public static function rolesThatAreNotAdmin(): array
    {
        return [
            'support' => [InternalRole::Support],
            'seller' => [InternalRole::Seller],
        ];
    }

    public function testAnAdminCanChangeTheStatusOfAnyAccount(): void
    {
        $company = Company::factory()->create();

        $this->assertTrue(Gate::forUser($this->userWith(InternalRole::Admin))->allows('changeStatus', $company));
    }

    #[DataProvider('rolesThatAreNotAdmin')]
    public function testOtherInternalRolesCannot(InternalRole $role): void
    {
        $company = Company::factory()->create();

        $this->assertFalse(Gate::forUser($this->userWith($role))->allows('changeStatus', $company));
    }

    public function testBeingTheOwnerOfTheAccountDoesNotGiveIt(): void
    {
        $owner = CompanyMember::factory()->owner()->create();

        $this->assertFalse(Gate::forUser($owner->user)->allows('changeStatus', $owner->company));
    }

    public function testAUserWithNoRoleCannot(): void
    {
        $this->assertFalse(Gate::forUser(User::factory()->create())->allows('changeStatus', Company::factory()->create()));
    }

    /**
     * Create a user who has the given internal role.
     */
    private function userWith(InternalRole $role): User
    {
        Role::findOrCreate($role->value, 'web');

        return User::factory()->create()->assignRole($role->value);
    }
}
