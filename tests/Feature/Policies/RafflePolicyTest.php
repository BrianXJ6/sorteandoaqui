<?php

namespace Tests\Feature\Policies;

use App\Enums\Users\InternalRole;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RafflePolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function abilities(): array
    {
        return [
            'view any' => ['viewAny'],
            'create' => ['create'],
            'view' => ['view'],
            'update' => ['update'],
            'publish' => ['publish'],
            'manage sales' => ['manageSales'],
            'register result' => ['registerResult'],
        ];
    }

    #[DataProvider('abilities')]
    public function testAllowsTheOwner(string $ability): void
    {
        $raffle = Raffle::factory()->create();
        $owner = CompanyMember::factory()->owner()->for($raffle->company)->create()->user;

        $this->assertTrue($this->allows($owner, $ability, $raffle));
    }

    #[DataProvider('abilities')]
    public function testAllowsACollaboratorBecauseTheyManageTheRaffles(string $ability): void
    {
        $raffle = Raffle::factory()->create();
        $collaborator = CompanyMember::factory()->for($raffle->company)->create()->user;

        $this->assertTrue($this->allows($collaborator, $ability, $raffle));
    }

    #[DataProvider('abilities')]
    public function testDeniesAMemberOfAnotherCompany(string $ability): void
    {
        $raffle = Raffle::factory()->create();
        $stranger = CompanyMember::factory()->owner()->create()->user;

        $this->assertFalse($this->allows($stranger, $ability, $raffle));
    }

    #[DataProvider('abilities')]
    public function testDeniesAUserWithoutAnyCompany(string $ability): void
    {
        $raffle = Raffle::factory()->create();

        $this->assertFalse($this->allows(User::factory()->create(), $ability, $raffle));
    }

    /**
     * Ask the gate whether the user has the ability, passing what the ability needs.
     */
    private function allows(User $user, string $ability, Raffle $raffle): bool
    {
        $arguments = in_array($ability, ['viewAny', 'create'], true)
            ? [Raffle::class, $raffle->company]
            : $raffle;

        return Gate::forUser($user)->allows($ability, $arguments);
    }

    /**
     * @return array<string, array{?InternalRole, bool}>
     */
    public static function whoCanCorrect(): array
    {
        return [
            'admin' => [InternalRole::Admin, true],
            'support' => [InternalRole::Support, true],
            'seller' => [InternalRole::Seller, false],
            'no role' => [null, false],
        ];
    }

    #[DataProvider('whoCanCorrect')]
    public function testOnlyTheAdminAndTheSupportCanCorrectTheLockedFields(?InternalRole $role, bool $expected): void
    {
        $user = $role === null ? User::factory()->create() : User::factory()->internal($role)->create();

        $this->assertSame($expected, Gate::forUser($user)->allows('correct', Raffle::factory()->active()->create()));
    }

    public function testTheOwnerOfTheRaffleCannotCorrectItsLockedFields(): void
    {
        $raffle = Raffle::factory()->active()->create();
        $owner = CompanyMember::factory()->owner()->for($raffle->company)->create()->user;

        $this->assertFalse(Gate::forUser($owner)->allows('correct', $raffle));
    }
}
