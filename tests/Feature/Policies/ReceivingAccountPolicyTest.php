<?php

namespace Tests\Feature\Policies;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReceivingAccountPolicyTest extends TestCase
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
            'set default' => ['setDefault'],
            'delete' => ['delete'],
        ];
    }

    #[DataProvider('abilities')]
    public function testAllowsTheOwnerOfTheCompany(string $ability): void
    {
        [$company, $account] = $this->companyWithAnAccount();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;

        $this->assertTrue($this->allows($owner, $ability, $company, $account));
    }

    #[DataProvider('abilities')]
    public function testDeniesACollaboratorBecauseTheyHaveNoAccessToBilling(string $ability): void
    {
        [$company, $account] = $this->companyWithAnAccount();
        $collaborator = CompanyMember::factory()->for($company)->create()->user;

        $this->assertFalse($this->allows($collaborator, $ability, $company, $account));
    }

    #[DataProvider('abilities')]
    public function testDeniesAnOwnerOfAnotherCompany(string $ability): void
    {
        [$company, $account] = $this->companyWithAnAccount();
        $stranger = CompanyMember::factory()->owner()->create()->user;

        $this->assertFalse($this->allows($stranger, $ability, $company, $account));
    }

    #[DataProvider('abilities')]
    public function testDeniesAUserWithoutAnyCompany(string $ability): void
    {
        [$company, $account] = $this->companyWithAnAccount();

        $this->assertFalse($this->allows(User::factory()->create(), $ability, $company, $account));
    }

    /**
     * Create a company that already has one receiving account.
     *
     * @return array{Company, ReceivingAccount}
     */
    private function companyWithAnAccount(): array
    {
        $company = Company::factory()->create();

        return [$company, ReceivingAccount::factory()->for($company)->default()->create()];
    }

    /**
     * Ask the gate whether the user has the ability, passing what the ability needs.
     */
    private function allows(User $user, string $ability, Company $company, ReceivingAccount $account): bool
    {
        $arguments = in_array($ability, ['viewAny', 'create'], true)
            ? [ReceivingAccount::class, $company]
            : $account;

        return Gate::forUser($user)->allows($ability, $arguments);
    }
}
