<?php

namespace Tests\Feature\Support;

use App\Enums\Raffles\RaffleStatus;
use App\Enums\Users\InternalRole;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\RaffleReport;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SupportRafflesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{?InternalRole}>
     */
    public static function whoIsNotSupport(): array
    {
        return [
            'a user with no role' => [null],
            'seller' => [InternalRole::Seller],
        ];
    }

    /**
     * @return array<string, array{InternalRole}>
     */
    public static function whoWorksInTheSupport(): array
    {
        return [
            'support' => [InternalRole::Support],
            'admin' => [InternalRole::Admin],
        ];
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $this->get(route('support.raffles.index'))->assertRedirect(route('login'));
    }

    #[DataProvider('whoIsNotSupport')]
    public function testTheAreaDoesNotExistForWhoDoesNotWorkInTheSupport(?InternalRole $role): void
    {
        $user = $role === null ? User::factory()->create() : User::factory()->internal($role)->create();

        $this->actingAs($user)->get(route('support.raffles.index'))->assertNotFound();
    }

    public function testTheOwnerOfARaffleDoesNotGetInEither(): void
    {
        $owner = CompanyMember::factory()->owner()->create()->user;

        $this->actingAs($owner)->get(route('support.raffles.index'))->assertNotFound();
    }

    #[DataProvider('whoWorksInTheSupport')]
    public function testTheSupportAndTheAdminCanOpenIt(InternalRole $role): void
    {
        $this->actingAs(User::factory()->internal($role)->create())
            ->get(route('support.raffles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('support/raffles'));
    }

    public function testListsTheRafflesNewestFirstWithTheAccountTheyBelongTo(): void
    {
        Raffle::factory()->active()->for(Company::factory()->state(['name' => 'Padaria do Zé']))->create(['prize_name' => 'Cesta', 'number_price_cents' => 550]);
        Raffle::factory()->for(Company::factory()->suspended()->state(['name' => 'Loja da Ana']))->create(['prize_name' => 'Bolsa']);

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.raffles.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('raffles', 2)
                ->where('raffles.0.prize_name', 'Bolsa')
                ->where('raffles.0.company_name', 'Loja da Ana')
                ->where('raffles.0.company_status_label', 'Suspensa')
                ->where('raffles.0.status', 'draft')
                ->where('raffles.0.can_correct', false)
                ->where('raffles.1.prize_name', 'Cesta')
                ->where('raffles.1.number_price', '5,50')
                ->where('raffles.1.can_correct', true));
    }

    public function testShowsNothingFinancialAndNoBuyers(): void
    {
        $account = ReceivingAccount::factory()->default()->create(['pix_key' => '529.982.247-25', 'holder_name' => 'Titular Reservado']);
        $raffle = Raffle::factory()->active()->for($account->company)->create(['receiving_account_id' => $account->id]);
        Purchase::factory()->paid()->for($raffle)->create([
            'buyer_name' => 'Fulano Zyrkowski',
            'buyer_email' => 'fulano.zyrkowski@example.com',
            'buyer_phone' => '81999990000',
            'amount_cents' => 987_654,
        ]);

        $response = $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.raffles.index'))
            ->assertOk();

        foreach (['529.982.247-25', 'Titular Reservado', 'Zyrkowski', 'fulano.zyrkowski@example.com', '81999990000', '9.876,54', '987654'] as $secret) {
            $response->assertDontSee($secret, false);
        }
    }

    public function testEachRowHasExactlyTheFieldsOfAttendanceAndNoSalesData(): void
    {
        Raffle::factory()->active()->create();

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.raffles.index'))
            ->assertInertia(fn (Assert $page) => $page->where('raffles.0', fn ($row) => array_keys($row->toArray()) === [
                'id', 'prize_name', 'slug', 'status', 'status_label', 'tier_label', 'modality_label',
                'total_numbers', 'number_price', 'company_name', 'company_status_label', 'published_at', 'open_reports', 'can_correct',
            ]));
    }

    public function testCountsOnlyTheOpenReportsOfEachRaffle(): void
    {
        $raffle = Raffle::factory()->active()->create();
        RaffleReport::factory()->count(2)->for($raffle)->create();
        RaffleReport::factory()->dismissed()->for($raffle)->create();
        RaffleReport::factory()->escalated()->for($raffle)->create();
        $other = Raffle::factory()->active()->create();

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.raffles.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffles.0.id', $other->id)->where('raffles.0.open_reports', 0)
                ->where('raffles.1.id', $raffle->id)->where('raffles.1.open_reports', 2));
    }

    public function testFiltersByStatus(): void
    {
        Raffle::factory()->create(['prize_name' => 'Rascunho']);
        Raffle::factory()->active()->create(['prize_name' => 'No ar']);

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.raffles.index', ['status' => RaffleStatus::Active->value]))
            ->assertInertia(fn (Assert $page) => $page->has('raffles', 1)->where('raffles.0.prize_name', 'No ar'));
    }

    public function testSearchesByThePrizeTheLinkOrTheNameOfTheAccount(): void
    {
        Raffle::factory()->active()->for(Company::factory()->state(['name' => 'Rifas do Beto']))->create(['prize_name' => 'Moto Honda', 'slug' => 'moto-honda-k3x9ab']);
        Raffle::factory()->active()->create(['prize_name' => 'Outra coisa']);
        $support = User::factory()->internal(InternalRole::Support)->create();

        foreach (['honda', 'K3X9AB', 'beto'] as $term) {
            $this->actingAs($support)
                ->get(route('support.raffles.index', ['q' => $term]))
                ->assertInertia(fn (Assert $page) => $page->has('raffles', 1)->where('raffles.0.prize_name', 'Moto Honda'));
        }
    }

    public function testASearchWithAPercentSignLooksForThePercentSign(): void
    {
        Raffle::factory()->active()->create(['prize_name' => '100% de desconto']);
        Raffle::factory()->active()->create(['prize_name' => 'Cesta']);

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.raffles.index', ['q' => '%']))
            ->assertInertia(fn (Assert $page) => $page->has('raffles', 1)->where('raffles.0.prize_name', '100% de desconto'));
    }

    public function testPaginatesTheList(): void
    {
        Raffle::factory()->count(26)->create();

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.raffles.index'))
            ->assertInertia(fn (Assert $page) => $page->has('raffles', 25)->where('pagination.last_page', 2));
    }
}
