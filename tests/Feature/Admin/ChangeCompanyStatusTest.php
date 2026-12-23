<?php

namespace Tests\Feature\Admin;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Users\InternalRole;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChangeCompanyStatusTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'missing status' => [['status' => ''], 'status'],
            'status that does not exist' => [['status' => 'banida'], 'status'],
            'suspending without a reason' => [['status' => 'suspended', 'reason' => ''], 'reason'],
            'blocking with a reason of spaces' => [['status' => 'blocked', 'reason' => '   '], 'reason'],
            'reason that is too long' => [['status' => 'suspended', 'reason' => 'a'], 'reason'],
        ];
    }

    public function testAnAdminSuspendsAnAccountWithAReasonAndGoesBack(): void
    {
        $company = Company::factory()->create();

        $this->actingAs(User::factory()->internal()->create())
            ->from('/admin/empresas')
            ->patch(route('admin.companies.status', $company), ['status' => 'suspended', 'reason' => 'Denúncias de compradores.'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/empresas');

        $this->assertSame(CompanyStatus::Suspended, $company->fresh()->status);
        $this->assertSame('Denúncias de compradores.', $company->fresh()->status_reason);
    }

    public function testBlocksAndThenReactivatesClearingTheReason(): void
    {
        $company = Company::factory()->create();
        $admin = User::factory()->internal()->create();

        $this->actingAs($admin)->patch(route('admin.companies.status', $company), ['status' => 'blocked', 'reason' => 'Fraude comprovada.']);
        $this->assertSame(CompanyStatus::Blocked, $company->fresh()->status);

        $this->actingAs($admin)->patch(route('admin.companies.status', $company), ['status' => 'active']);

        $this->assertSame(CompanyStatus::Active, $company->fresh()->status);
        $this->assertNull($company->fresh()->status_reason);
    }

    public function testRecordsInTheAuditTrailWhoChangedItAndWhy(): void
    {
        config(['audit.console' => true]);
        $company = Company::factory()->create();
        $admin = User::factory()->internal()->create();

        $this->actingAs($admin)->patch(route('admin.companies.status', $company), ['status' => 'suspended', 'reason' => 'Em análise.']);

        $audit = Audit::query()->where('auditable_id', $company->id)->firstOrFail();
        $this->assertSame($admin->id, $audit->user_id);
        $this->assertSame('suspended', $audit->new_values['status']);
        $this->assertSame('Em análise.', $audit->new_values['status_reason']);
    }

    public function testFindsAnAccountThatTheAdminDoesNotBelongTo(): void
    {
        $company = CompanyMember::factory()->owner()->create()->company;

        $this->actingAs(User::factory()->internal()->create())
            ->patch(route('admin.companies.status', $company), ['status' => 'suspended', 'reason' => 'Em análise.'])
            ->assertSessionHasNoErrors();

        $this->assertSame(CompanyStatus::Suspended, $company->fresh()->status);
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputAndChangesNothing(array $input, string $field): void
    {
        $company = Company::factory()->create();
        $input = $field === 'reason' && ($input['reason'] ?? '') === 'a' ? [...$input, 'reason' => str_repeat('a', Company::STATUS_REASON_MAX_LENGTH + 1)] : $input;

        $this->actingAs(User::factory()->internal()->create())
            ->patch(route('admin.companies.status', $company), $input)
            ->assertSessionHasErrors($field);

        $this->assertSame(CompanyStatus::Active, $company->fresh()->status);
        $this->assertNull($company->fresh()->status_reason);
    }

    public function testExplainsThatTheReasonIsRequired(): void
    {
        $company = Company::factory()->create();

        $this->actingAs(User::factory()->internal()->create())
            ->patch(route('admin.companies.status', $company), ['status' => 'suspended'])
            ->assertSessionHasErrors(['reason' => 'Informe o motivo: o organizador vai lê-lo.']);
    }

    public function testNobodyElseCanChangeIt(): void
    {
        $member = CompanyMember::factory()->owner()->create();
        $users = [
            'owner of the account' => $member->user,
            'support' => User::factory()->internal(InternalRole::Support)->create(),
            'seller' => User::factory()->internal(InternalRole::Seller)->create(),
            'a user with no role' => User::factory()->create(),
        ];

        foreach ($users as $who => $user) {
            $this->actingAs($user)
                ->patch(route('admin.companies.status', $member->company), ['status' => 'blocked', 'reason' => 'Tentativa.'])
                ->assertNotFound();

            $this->assertSame(CompanyStatus::Active, $member->company->fresh()->status, "Changed by {$who}.");
        }
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $company = Company::factory()->create();

        $this->patch(route('admin.companies.status', $company), ['status' => 'blocked', 'reason' => 'x'])->assertRedirect(route('login'));

        $this->assertSame(CompanyStatus::Active, $company->fresh()->status);
    }

    public function testAnUnknownAccountIsNotFound(): void
    {
        $this->actingAs(User::factory()->internal()->create())
            ->patch('/admin/empresas/nao-existe/status', ['status' => 'suspended', 'reason' => 'x'])
            ->assertNotFound();
    }

    public function testTheOrganizerFeelsItAtOnceAndGetsBackWhenReactivated(): void
    {
        $member = CompanyMember::factory()->owner()->create();
        $admin = User::factory()->internal()->create();
        $this->actingAs($member->user)->get(route('company.dashboard', $member->company))->assertOk();

        $this->actingAs($admin)->patch(route('admin.companies.status', $member->company), ['status' => 'suspended', 'reason' => 'Em análise.']);
        $this->actingAs($member->user)->get(route('company.dashboard', $member->company))->assertForbidden();

        $this->actingAs($admin)->patch(route('admin.companies.status', $member->company), ['status' => 'active']);
        $this->actingAs($member->user)->get(route('company.dashboard', $member->company))->assertOk();
    }
}
