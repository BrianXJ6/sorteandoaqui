<?php

namespace Tests\Feature\Admin;

use App\Actions\Companies\ChangeCompanyStatusAction;
use App\DTOs\Companies\CompanyStatusChangeDto;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Users\InternalRole;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use OwenIt\Auditing\Models\Audit;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAuditsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{?InternalRole}>
     */
    public static function whoIsNotAdmin(): array
    {
        return [
            'a user with no role' => [null],
            'support' => [InternalRole::Support],
            'seller' => [InternalRole::Seller],
        ];
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $this->get(route('admin.audits.index'))->assertRedirect(route('login'));
    }

    #[DataProvider('whoIsNotAdmin')]
    public function testTheAreaDoesNotExistForWhoIsNotAdmin(?InternalRole $role): void
    {
        $user = $role === null ? User::factory()->create() : User::factory()->internal($role)->create();

        $this->actingAs($user)->get(route('admin.audits.index'))->assertNotFound();
    }

    public function testListsTheStatusChangesOfAccountsWithWhoWhatAndWhy(): void
    {
        config(['audit.console' => true]);
        $admin = User::factory()->internal(InternalRole::Admin)->create(['name' => 'Ana Admin']);
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);
        $this->actingAs($admin);
        app(ChangeCompanyStatusAction::class)->handle($company, new CompanyStatusChangeDto(CompanyStatus::Suspended, 'Denúncias de compradores.'));

        $this->get(route('admin.audits.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/audits')
                ->where('filter.kind', null)
                ->has('audits', 1)
                ->where('audits.0.who', 'Ana Admin')
                ->where('audits.0.event', 'Status da conta alterado')
                ->where('audits.0.kind', 'company')
                ->where('audits.0.subject', ['name' => 'Padaria do Zé', 'detail' => null])
                ->where('audits.0.before', ['status' => 'active', 'status_reason' => null])
                ->where('audits.0.after', ['status' => 'suspended', 'status_reason' => 'Denúncias de compradores.'])
                ->where('audits.0.reason', 'Denúncias de compradores.'));
    }

    public function testListsTheCorrectionsOfRafflesWithTheCompanyAndTheReason(): void
    {
        $raffle = Raffle::factory()->active()->create(['prize_name' => 'Cesta de café']);
        $support = User::factory()->internal(InternalRole::Support)->create(['name' => 'Beto Suporte']);
        $this->audit($raffle, 'support_correction', $support, ['prize_name' => 'Cesta'], ['prize_name' => 'Cesta de café', 'reason' => 'Erro de digitação.']);

        $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())
            ->get(route('admin.audits.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('audits.0.who', 'Beto Suporte')
                ->where('audits.0.event', 'Correção de sorteio pelo Suporte')
                ->where('audits.0.kind', 'raffle')
                ->where('audits.0.subject', ['name' => 'Cesta de café', 'detail' => $raffle->company->name])
                ->where('audits.0.before', ['prize_name' => 'Cesta'])
                ->where('audits.0.after', ['prize_name' => 'Cesta de café'])
                ->where('audits.0.reason', 'Erro de digitação.'));
    }

    public function testFiltersByAccountsOrRaffles(): void
    {
        $company = Company::factory()->create();
        $raffle = Raffle::factory()->active()->create();
        $this->audit($company, 'updated', null, ['status' => 'active'], ['status' => 'blocked']);
        $this->audit($raffle, 'support_correction', null, ['prize_name' => 'A'], ['prize_name' => 'B', 'reason' => 'x']);
        $admin = User::factory()->internal(InternalRole::Admin)->create();

        $this->actingAs($admin)->get(route('admin.audits.index'))->assertInertia(fn (Assert $page) => $page->has('audits', 2));
        $this->actingAs($admin)->get(route('admin.audits.index', ['kind' => 'company']))
            ->assertInertia(fn (Assert $page) => $page->where('filter.kind', 'company')->has('audits', 1)->where('audits.0.kind', 'company'));
        $this->actingAs($admin)->get(route('admin.audits.index', ['kind' => 'raffle']))
            ->assertInertia(fn (Assert $page) => $page->where('filter.kind', 'raffle')->has('audits', 1)->where('audits.0.kind', 'raffle'));
        $this->actingAs($admin)->get(route('admin.audits.index', ['kind' => 'banana']))
            ->assertInertia(fn (Assert $page) => $page->where('filter.kind', null)->has('audits', 2));
    }

    public function testNewestFirstAndPaged(): void
    {
        $company = Company::factory()->create();
        foreach (range(1, 31) as $n) {
            $this->audit($company, 'updated', null, ['status' => 'active'], ['status' => 'suspended', 'status_reason' => "motivo {$n}"]);
        }

        $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())
            ->get(route('admin.audits.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('audits', 30)
                ->where('audits.0.reason', 'motivo 31')
                ->where('pagination.last_page', 2)
                ->whereNot('pagination.next_url', null));
    }

    public function testASubjectThatWasRemovedIsShownAsSuchAndAnAutomaticEventHasNoPerson(): void
    {
        $company = Company::factory()->create();
        $this->audit($company, 'updated', null, ['status' => 'active'], ['status' => 'blocked']);
        $company->delete();

        $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())
            ->get(route('admin.audits.index'))
            ->assertInertia(fn (Assert $page) => $page->where('audits.0.subject.name', '(removido)')->where('audits.0.who', null));
    }

    public function testEachRowHasExactlyTheFieldsOfTheTrailAndNeverTheAddressOfThePerson(): void
    {
        $this->audit(Company::factory()->create(), 'updated', User::factory()->create(), ['status' => 'active'], ['status' => 'blocked'], '203.0.113.9');

        $response = $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())->get(route('admin.audits.index'));

        $response->assertInertia(fn (Assert $page) => $page->where('audits.0', fn ($row) => array_keys($row->toArray()) === [
            'id', 'when', 'who', 'event', 'kind', 'subject', 'before', 'after', 'reason',
        ]));
        $this->assertStringNotContainsString('203.0.113.9', $response->getContent());
    }

    public function testTheStatusReasonIsShownEvenWhenOnlyThatFieldChanged(): void
    {
        $this->audit(Company::factory()->create(), 'updated', null, ['status_reason' => 'a'], ['status_reason' => 'b']);

        $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())
            ->get(route('admin.audits.index'))
            ->assertInertia(fn (Assert $page) => $page->where('audits.0.reason', 'b'));
    }

    /**
     * Record an entry of the trail for a model, as the auditing package would.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     */
    private function audit(object $model, string $event, ?User $user, array $old, array $new, string $ip = '127.0.0.1'): void
    {
        $audit = new Audit();
        $audit->forceFill([
            'user_type' => $user === null ? null : $user->getMorphClass(),
            'user_id' => $user?->id,
            'event' => $event,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'url' => 'http://localhost/test',
            'ip_address' => $ip,
            'user_agent' => 'phpunit',
            'tags' => null,
        ])->save();
    }
}
