<?php

namespace Tests\Feature\Raffles;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleTier;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\RafflePackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RafflePackagesControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testShowsTheFormWithWhatWasSavedAndTheFinalPrices(): void
    {
        [$user, $company, $raffle] = $this->quotaDraft();
        RafflePackage::factory()->for($raffle)->of(100)->create();
        RafflePackage::factory()->for($raffle)->of(50, 1_200)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.packages.edit', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/packages')
                ->where('raffle.allowed', true)
                ->where('raffle.is_draft', true)
                ->where('raffle.total_numbers', 200)
                ->where('raffle.number_price', '0,25')
                ->where('raffle.max_simultaneous_reservations', 200)
                ->where('packages', [
                    ['quantity' => 50, 'total' => '12,00', 'price' => '12,00', 'is_promotion' => true],
                    ['quantity' => 100, 'total' => '', 'price' => '25,00', 'is_promotion' => false],
                ])
                ->where('limits', ['packages' => 8, 'min_quantity' => 2]));
    }

    public function testARaffleOfFixedNumbersIsToldItHasNoPackages(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->for($member->company)->create();

        $this->actingAs($member->user)
            ->get(route('company.raffles.packages.edit', [$member->company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.allowed', false));
    }

    public function testSavesTheFormIgnoringBlankRowsAndReadingThePriceInReais(): void
    {
        [$user, $company, $raffle] = $this->quotaDraft();

        $this->actingAs($user)
            ->patch(route('company.raffles.packages.update', [$company, $raffle]), ['packages' => [
                ['quantity' => '50', 'total' => '12,00'],
                ['quantity' => '', 'total' => ''],
                ['quantity' => '100', 'total' => ''],
                ['quantity' => '20', 'total' => '4.5'],
            ]])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('company.raffles.show', [$company, $raffle]));

        $this->assertSame([[20, 450], [50, 1_200], [100, null]], $raffle->packages()->orderBy('quantity')->get()->map(fn (RafflePackage $p): array => [$p->quantity, $p->total_cents])->all());
    }

    public function testRefusesAQuantityThatIsNotANumberAndAPriceThatIsNotMoney(): void
    {
        [$user, $company, $raffle] = $this->quotaDraft();
        $url = route('company.raffles.packages.update', [$company, $raffle]);

        $this->actingAs($user)->patch($url, ['packages' => [['quantity' => 'abc', 'total' => '']]])->assertSessionHasErrors('packages.0.quantity');
        $this->actingAs($user)->patch($url, ['packages' => [['quantity' => '', 'total' => '5,00']]])->assertSessionHasErrors('packages.0.quantity');
        $this->actingAs($user)->patch($url, ['packages' => [['quantity' => '50', 'total' => 'doze']]])->assertSessionHasErrors('packages.0.total');
        $this->actingAs($user)->patch($url, ['packages' => [['quantity' => '50', 'total' => '1,234']]])->assertSessionHasErrors('packages.0.total');

        $this->assertSame(0, $raffle->packages()->count());
    }

    public function testShowsTheRulesOfThePackagesAsErrorsOnTheField(): void
    {
        [$user, $company, $raffle] = $this->quotaDraft();
        $url = route('company.raffles.packages.update', [$company, $raffle]);

        $this->actingAs($user)->patch($url, ['packages' => [['quantity' => '50', 'total' => '12,51']]])
            ->assertSessionHasErrors(['packages' => 'O valor do pacote de 50 cotas não pode passar de R$ 12,50, que é o preço cheio.']);
        $this->actingAs($user)->patch($url, ['packages' => [['quantity' => '1', 'total' => '']]])->assertSessionHasErrors('packages');
        $this->actingAs($user)->patch($url, ['packages' => [['quantity' => '50', 'total' => ''], ['quantity' => '050', 'total' => '1']]])
            ->assertSessionHasErrors(['packages' => 'Dois pacotes não podem ter a mesma quantidade.']);

        $raffle->forceFill(['max_simultaneous_reservations' => 40])->save();
        $this->actingAs($user)->patch($url, ['packages' => [['quantity' => '50', 'total' => '']]])
            ->assertSessionHasErrors(['packages' => 'O maior pacote tem 50 cotas e o limite de reservas por comprador é 40. Aumente o limite nas regras antes.']);
    }

    public function testARaffleOfFixedNumbersCannotSavePackages(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->for($member->company)->create();

        $this->actingAs($member->user)
            ->patch(route('company.raffles.packages.update', [$member->company, $raffle]), ['packages' => [['quantity' => '5', 'total' => '']]])
            ->assertSessionHasErrors('packages');
    }

    public function testAPublishedRaffleCannotChangeItsPackagesButStillShowsThem(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->active()->for($member->company)->create(['modality' => RaffleModality::RandomQuotas, 'tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 25, 'max_simultaneous_reservations' => 200]);
        RafflePackage::factory()->for($raffle)->of(50, 1_200)->create();

        $this->actingAs($member->user)
            ->patch(route('company.raffles.packages.update', [$member->company, $raffle]), ['packages' => []])
            ->assertSessionHasErrors('packages');
        $this->actingAs($member->user)
            ->get(route('company.raffles.packages.edit', [$member->company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.is_draft', false)->has('packages', 1));

        $this->assertSame(1, $raffle->packages()->count());
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $raffle = Raffle::factory()->create();

        $this->get(route('company.raffles.packages.edit', [$raffle->company, $raffle]))->assertRedirect(route('login'));
        $this->patch(route('company.raffles.packages.update', [$raffle->company, $raffle]), [])->assertRedirect(route('login'));
    }

    public function testHidesTheRaffleFromAUserWhoDoesNotBelongToTheCompanyOrToAnotherCompany(): void
    {
        [$user, $company, $raffle] = $this->quotaDraft();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get(route('company.raffles.packages.edit', [$company, $raffle]))->assertNotFound();
        $this->actingAs($stranger)->patch(route('company.raffles.packages.update', [$company, $raffle]), ['packages' => []])->assertNotFound();
        $this->actingAs($user)->get(route('company.raffles.packages.edit', [$company, Raffle::factory()->create()]))->assertNotFound();
    }

    /**
     * Create a draft of random quotas, 200 quotas of R$ 0,25, and a member of its company.
     *
     * @return array{User, Company, Raffle}
     */
    private function quotaDraft(): array
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->for($member->company)->create([
            'modality' => RaffleModality::RandomQuotas,
            'tier' => RaffleTier::Basic,
            'total_numbers' => 200,
            'number_price_cents' => 25,
            'max_simultaneous_reservations' => 200,
        ]);

        return [$member->user, $member->company, $raffle];
    }
}
