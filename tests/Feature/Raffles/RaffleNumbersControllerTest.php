<?php

namespace Tests\Feature\Raffles;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleTier;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RaffleNumbersControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function endpoints(): array
    {
        return [
            'show the step' => ['edit'],
            'save the step' => ['update'],
        ];
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function typedPrices(): array
    {
        return [
            'with a comma and two places' => ['2,50', 250],
            'with a dot' => ['2.50', 250],
            'with one decimal place' => ['2,5', 250],
            'with no decimal places' => ['10', 1_000],
            'with cents only' => ['0,05', 5],
            'the smallest price' => ['0,01', 1],
            'the largest price' => ['10000,00', 1_000_000],
            'a value that floating point gets wrong' => ['1,15', 115],
            'another one that floating point gets wrong' => ['0,29', 29],
        ];
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'quantity missing' => [['total_numbers' => ''], 'total_numbers'],
            'quantity below the minimum' => [['total_numbers' => '1'], 'total_numbers'],
            'quantity above the maximum' => [['total_numbers' => '100001'], 'total_numbers'],
            'quantity that is not a number' => [['total_numbers' => 'dez'], 'total_numbers'],
            'quantity with decimals' => [['total_numbers' => '10.5'], 'total_numbers'],
            'price missing' => [['number_price' => ''], 'number_price'],
            'price that is not a number' => [['number_price' => 'abc'], 'number_price'],
            'price with three decimal places' => [['number_price' => '1,234'], 'number_price'],
            'negative price' => [['number_price' => '-1'], 'number_price'],
            'price of zero' => [['number_price' => '0,00'], 'number_price'],
            'price above the maximum' => [['number_price' => '10000,01'], 'number_price'],
            'modality missing' => [['modality' => ''], 'modality'],
            'unknown modality' => [['modality' => 'lottery'], 'modality'],
        ];
    }

    public function testShowsTheSecondStepWithTheSavedValues(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create([
            'modality' => RaffleModality::RandomQuotas,
            'total_numbers' => 200,
            'number_price_cents' => 250,
            'tier' => RaffleTier::Basic,
        ]);

        $this->actingAs($user)
            ->get(route('company.raffles.numbers.edit', [$company, $raffle]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/numbers')
                ->where('raffle.total_numbers', 200)
                ->where('raffle.number_price', '2,50')
                ->where('raffle.modality', 'random_quotas')
                ->where('raffle.tier_label', 'Básica')
                ->where('raffle.potential_revenue', '500,00')
                ->where('raffle.locked', false)
                ->has('modalities', 2));
    }

    public function testShowsAnEmptyStepWhenOnlyTheFirstOneIsDone(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->firstStepOnly()->for($company)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.numbers.edit', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffle.total_numbers', null)
                ->where('raffle.number_price', null)
                ->where('raffle.tier_label', null)
                ->where('raffle.potential_revenue', null));
    }

    #[DataProvider('typedPrices')]
    public function testConvertsThePriceTypedInReaisToCents(string $typed, int $expectedCents): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->firstStepOnly()->for($company)->create();

        $this->actingAs($user)
            ->patch(route('company.raffles.numbers.update', [$company, $raffle]), $this->payload(['number_price' => $typed]))
            ->assertSessionHasNoErrors();

        $this->assertSame($expectedCents, $raffle->fresh()->number_price_cents);
    }

    public function testSavesTheNumbersAndClassifiesTheTier(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->firstStepOnly()->for($company)->create();

        $this->actingAs($user)
            ->patch(route('company.raffles.numbers.update', [$company, $raffle]), $this->payload([
                'total_numbers' => '200',
                'number_price' => '2',
                'modality' => 'random_quotas',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('company.raffles.rules.edit', [$company, $raffle]));

        $fresh = $raffle->fresh();
        $this->assertSame(200, $fresh->total_numbers);
        $this->assertSame(RaffleModality::RandomQuotas, $fresh->modality);
        $this->assertSame(RaffleTier::Basic, $fresh->tier);
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputAndChangesNothing(array $overrides, string $field): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($user)
            ->patch(route('company.raffles.numbers.update', [$company, $raffle]), $this->payload($overrides))
            ->assertSessionHasErrors($field);

        $this->assertSame(10, $raffle->fresh()->total_numbers);
        $this->assertSame(500, $raffle->fresh()->number_price_cents);
    }

    public function testShowsAModalityThatIsNotAllowedAsAFormError(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($user)
            ->patch(route('company.raffles.numbers.update', [$company, $raffle]), $this->payload(['modality' => 'random_quotas']))
            ->assertSessionHasErrors('modality');

        $this->assertSame(RaffleModality::FixedNumbers, $raffle->fresh()->modality);
    }

    public function testShowsTheLockedNumbersOfAPublishedRaffleAsAFormError(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->active()->for($company)->create();

        $this->actingAs($user)
            ->patch(route('company.raffles.numbers.update', [$company, $raffle]), $this->payload(['number_price' => '0,01']))
            ->assertSessionHasErrors(['total_numbers' => 'Este campo não pode mais ser alterado depois que o sorteio é publicado.']);

        $this->assertSame(500, $raffle->fresh()->number_price_cents);
    }

    #[DataProvider('endpoints')]
    public function testSendsAGuestToTheLogin(string $endpoint): void
    {
        [, $company] = $this->memberWithCompany();

        $this->sendRequest($endpoint, $company, Raffle::factory()->for($company)->create())->assertRedirect(route('login'));
    }

    #[DataProvider('endpoints')]
    public function testHidesTheCompanyFromAUserWhoDoesNotBelongToIt(string $endpoint): void
    {
        [, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create();

        $this->sendRequest($endpoint, $company, $raffle, User::factory()->create())->assertNotFound();

        $this->assertSame(500, $raffle->fresh()->number_price_cents);
    }

    #[DataProvider('endpoints')]
    public function testDoesNotReachTheRaffleOfAnotherCompany(string $endpoint): void
    {
        [$user, $company] = $this->memberWithCompany();
        $foreign = Raffle::factory()->create();

        $this->sendRequest($endpoint, $company, $foreign, $user)->assertNotFound();

        $this->assertSame(500, $foreign->fresh()->number_price_cents);
    }

    /**
     * Create a collaborator of a new company, who can manage its raffles like an owner.
     *
     * @return array{User, Company}
     */
    private function memberWithCompany(): array
    {
        $member = CompanyMember::factory()->create();

        return [$member->user, $member->company];
    }

    /**
     * Build the input of the step, overriding only what the test cares about.
     *
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'total_numbers' => '10',
            'number_price' => '5,00',
            'modality' => 'fixed_numbers',
            ...$overrides,
        ];
    }

    /**
     * Call an endpoint as the given user, or as a guest when no user is given.
     */
    private function sendRequest(string $endpoint, Company $company, Raffle $raffle, ?User $user = null): TestResponse
    {
        if ($user !== null) {
            $this->actingAs($user);
        }

        return match ($endpoint) {
            'edit' => $this->get(route('company.raffles.numbers.edit', [$company, $raffle])),
            'update' => $this->patch(route('company.raffles.numbers.update', [$company, $raffle]), $this->payload(['number_price' => '0,01'])),
        };
    }
}
