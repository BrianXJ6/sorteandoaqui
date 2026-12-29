<?php

namespace Tests\Feature\Admin;

use App\Actions\Companies\ChangeCompanyStatusAction;
use App\DTOs\Companies\CompanyStatusChangeDto;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Users\InternalRole;
use App\Http\Controllers\Admin\AuditController;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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
    }

    public function testTheScreenTellsHowManyRowsADownloadCarries(): void
    {
        $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())
            ->get(route('admin.audits.index'))
            ->assertInertia(fn (Assert $page) => $page->where('exportLimit', AuditController::EXPORT_LIMIT));
    }

    public function testRefusesAKindThatDoesNotExist(): void
    {
        $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())
            ->get(route('admin.audits.index', ['kind' => 'banana']))
            ->assertSessionHasErrors('kind');
    }

    public function testShowsPurchasesAndReceivingAccountsWithWhatTheyAreAboutAndNeverWhoBought(): void
    {
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);
        $raffle = Raffle::factory()->active()->for($company)->create(['prize_name' => 'Bicicleta']);
        $purchase = Purchase::factory()->for($raffle)->create(['buyer_name' => 'Comprador Secreto', 'buyer_email' => 'secreto@example.com']);
        $account = ReceivingAccount::factory()->for($company)->create(['name' => 'Nubank']);
        $organizer = User::factory()->create(['name' => 'Zé Organizador']);
        $this->audit($purchase, 'payment_confirmed', $organizer, ['status' => 'under_review'], ['status' => 'paid', 'amount_cents' => 500]);
        $this->audit($account, 'receiving_account_created', $organizer, [], ['name' => 'Nubank']);
        $admin = User::factory()->internal(InternalRole::Admin)->create();

        $response = $this->actingAs($admin)->get(route('admin.audits.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('audits.1.kind', 'purchase')
            ->where('audits.1.event', 'Pagamento confirmado')
            ->where('audits.1.who', 'Zé Organizador')
            ->where('audits.1.subject', ['name' => "Compra nº {$purchase->id}", 'detail' => 'Bicicleta (Padaria do Zé)'])
            ->where('audits.1.after', ['status' => 'paid', 'amount_cents' => 500])
            ->where('audits.0.kind', 'receiving_account')
            ->where('audits.0.event', 'Conta de recebimento cadastrada')
            ->where('audits.0.subject', ['name' => 'Nubank', 'detail' => 'Padaria do Zé']));
        $this->assertStringNotContainsString('Comprador Secreto', $response->getContent());
        $this->assertStringNotContainsString('secreto@example.com', $response->getContent());
    }

    public function testFiltersByPurchasesOrReceivingAccounts(): void
    {
        $company = Company::factory()->create();
        $this->audit(Purchase::factory()->create(), 'payment_confirmed', null, ['status' => 'under_review'], ['status' => 'paid']);
        $this->audit(ReceivingAccount::factory()->create(), 'receiving_account_created', null, [], ['name' => 'X']);
        $this->audit($company, 'updated', null, ['status' => 'active'], ['status' => 'blocked']);
        $admin = User::factory()->internal(InternalRole::Admin)->create();

        $this->actingAs($admin)->get(route('admin.audits.index', ['kind' => 'purchase']))
            ->assertInertia(fn (Assert $page) => $page->has('audits', 1)->where('audits.0.kind', 'purchase'));
        $this->actingAs($admin)->get(route('admin.audits.index', ['kind' => 'receiving_account']))
            ->assertInertia(fn (Assert $page) => $page->has('audits', 1)->where('audits.0.kind', 'receiving_account'));
    }

    public function testFiltersByAPartOfTheNameOrOfTheEmailOfWhoDidIt(): void
    {
        $company = Company::factory()->create();
        $ana = User::factory()->create(['name' => 'Ana Souza', 'email' => 'ana@example.com']);
        $bruno = User::factory()->create(['name' => 'Bruno Lima', 'email' => 'bruno@outro.com.br']);
        $this->audit($company, 'updated', $ana, ['status' => 'active'], ['status' => 'suspended']);
        $this->audit($company, 'updated', $bruno, ['status' => 'suspended'], ['status' => 'active']);
        $this->audit($company, 'updated', null, ['status' => 'active'], ['status' => 'blocked']);
        $admin = User::factory()->internal(InternalRole::Admin)->create();

        $this->actingAs($admin)->get(route('admin.audits.index', ['q' => 'souza']))
            ->assertInertia(fn (Assert $page) => $page->has('audits', 1)->where('audits.0.who', 'Ana Souza')->where('filter.q', 'souza'));
        $this->actingAs($admin)->get(route('admin.audits.index', ['q' => '@outro.com']))
            ->assertInertia(fn (Assert $page) => $page->has('audits', 1)->where('audits.0.who', 'Bruno Lima'));
        $this->actingAs($admin)->get(route('admin.audits.index', ['q' => 'ninguém']))
            ->assertInertia(fn (Assert $page) => $page->has('audits', 0));
        $this->actingAs($admin)->get(route('admin.audits.index', ['q' => '   ']))
            ->assertInertia(fn (Assert $page) => $page->has('audits', 3)->where('filter.q', ''));
    }

    public function testTheSearchTreatsPercentAndUnderscoreAsPlainCharacters(): void
    {
        $company = Company::factory()->create();
        $this->audit($company, 'updated', User::factory()->create(['name' => 'Ana Souza']), ['status' => 'active'], ['status' => 'suspended']);
        $admin = User::factory()->internal(InternalRole::Admin)->create();

        $this->actingAs($admin)->get(route('admin.audits.index', ['q' => '%']))->assertInertia(fn (Assert $page) => $page->has('audits', 0));
        $this->actingAs($admin)->get(route('admin.audits.index', ['q' => 'A_a']))->assertInertia(fn (Assert $page) => $page->has('audits', 0));
    }

    public function testFiltersByPeriodIncludingTheWholeFirstAndLastDay(): void
    {
        $company = Company::factory()->create();
        $this->audit($company, 'updated', null, [], ['status' => 'a'], at: Carbon::parse('2026-12-09 23:59:59'));
        $this->audit($company, 'updated', null, [], ['status' => 'b'], at: Carbon::parse('2026-12-10 00:00:00'));
        $this->audit($company, 'updated', null, [], ['status' => 'c'], at: Carbon::parse('2026-12-12 23:59:59'));
        $this->audit($company, 'updated', null, [], ['status' => 'd'], at: Carbon::parse('2026-12-13 00:00:00'));
        $admin = User::factory()->internal(InternalRole::Admin)->create();

        $statuses = fn (array $filter) => collect($this->actingAs($admin)->get(route('admin.audits.index', $filter))->viewData('page')['props']['audits'])
            ->pluck('after.status')->sort()->values()->all();

        $this->assertSame(['b', 'c'], $statuses(['from' => '2026-12-10', 'to' => '2026-12-12']));
        $this->assertSame(['c', 'd'], $statuses(['from' => '2026-12-11']));
        $this->assertSame(['a', 'b'], $statuses(['to' => '2026-12-10']));
        $this->assertSame(['a', 'b', 'c', 'd'], $statuses([]));
    }

    public function testRefusesAnInvertedOrMalformedPeriod(): void
    {
        $admin = User::factory()->internal(InternalRole::Admin)->create();

        $this->actingAs($admin)->get(route('admin.audits.index', ['from' => '2026-12-12', 'to' => '2026-12-10']))->assertSessionHasErrors(['to' => 'O campo data final deve ser uma data igual ou posterior a data inicial.']);
        $this->actingAs($admin)->get(route('admin.audits.index', ['from' => '12/12/2026']))->assertSessionHasErrors('from');
        $this->actingAs($admin)->get(route('admin.audits.index', ['q' => str_repeat('a', 101)]))->assertSessionHasErrors('q');
    }

    public function testThePagesKeepTheFilters(): void
    {
        $company = Company::factory()->create();
        $ana = User::factory()->create(['name' => 'Ana Souza']);
        foreach (range(1, 31) as $n) {
            $this->audit($company, 'updated', $ana, ['status' => 'active'], ['status' => 'suspended', 'status_reason' => "motivo {$n}"]);
        }
        $admin = User::factory()->internal(InternalRole::Admin)->create();

        $this->actingAs($admin)->get(route('admin.audits.index', ['q' => 'souza', 'kind' => 'company']))
            ->assertInertia(fn (Assert $page) => $page->has('audits', 30)->where('pagination.last_page', 2)
                ->where('pagination.next_url', fn (string $url) => str_contains($url, 'q=souza') && str_contains($url, 'kind=company')));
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
    private function audit(object $model, string $event, ?User $user, array $old, array $new, string $ip = '127.0.0.1', ?Carbon $at = null): void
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
            'created_at' => $at ?? Carbon::now(),
        ])->save();
    }
}
