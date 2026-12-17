<?php

namespace Tests\Feature\Raffles;

use App\Enums\Raffles\RaffleStatus;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RaffleDetailsControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function endpoints(): array
    {
        return [
            'show the new raffle form' => ['create'],
            'start a raffle' => ['store'],
            'show the raffle form' => ['edit'],
            'change the raffle' => ['update'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function endpointsWithARaffleInTheUrl(): array
    {
        return [
            'show the raffle form' => ['edit'],
            'change the raffle' => ['update'],
        ];
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'missing prize' => [['prize_name' => ''], 'prize_name'],
            'prize too long' => [['prize_name' => str_repeat('a', 101)], 'prize_name'],
            'description too long' => [['description' => str_repeat('a', 2001)], 'description'],
        ];
    }

    public function testShowsTheFirstStepToAnOwnerAndToACollaborator(): void
    {
        $company = Company::factory()->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;
        $collaborator = CompanyMember::factory()->for($company)->create()->user;

        foreach ([$owner, $collaborator] as $user) {
            $this->actingAs($user)
                ->get(route('company.raffles.create', $company))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('raffles/details')
                    ->where('company.slug', $company->slug)
                    ->where('raffle', null));
        }
    }

    public function testStartsTheDraftWithTheCompanyDefaultAccountAndGoesToTheSecondStep(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $default = ReceivingAccount::factory()->for($company)->default()->create();

        $response = $this->actingAs($user)->post(route('company.raffles.store', $company), [
            'prize_name' => 'Cesta de café',
            'description' => 'Com 12 itens',
        ]);

        $raffle = $company->raffles()->firstOrFail();
        $response->assertRedirect(route('company.raffles.numbers.edit', [$company, $raffle]));
        $this->assertSame('Cesta de café', $raffle->prize_name);
        $this->assertSame(RaffleStatus::Draft, $raffle->status);
        $this->assertSame($default->id, $raffle->receiving_account_id);
    }

    public function testAcceptsARaffleWithoutDescription(): void
    {
        [$user, $company] = $this->memberWithCompany();

        $this->actingAs($user)
            ->post(route('company.raffles.store', $company), ['prize_name' => 'Cesta de café'])
            ->assertSessionHasNoErrors();

        $this->assertNull($company->raffles()->firstOrFail()->description);
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputAndStartsNothing(array $overrides, string $field): void
    {
        [$user, $company] = $this->memberWithCompany();

        $this->actingAs($user)
            ->post(route('company.raffles.store', $company), [...['prize_name' => 'Cesta'], ...$overrides])
            ->assertSessionHasErrors($field);

        $this->assertSame(0, $company->raffles()->count());
    }

    public function testShowsTheRaffleToBeEdited(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create(['prize_name' => 'Cesta', 'description' => 'Antiga']);

        $this->actingAs($user)
            ->get(route('company.raffles.details.edit', [$company, $raffle]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/details')
                ->where('raffle.id', $raffle->id)
                ->where('raffle.prize_name', 'Cesta')
                ->where('raffle.prize_locked', false));
    }

    public function testSaysThatThePrizeIsLockedOnAPublishedRaffle(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->active()->for($company)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.details.edit', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.prize_locked', true));
    }

    public function testChangesThePrizeAndTheDescriptionOfADraft(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create(['prize_name' => 'Cesta', 'description' => 'Antiga']);

        $this->actingAs($user)
            ->patch(route('company.raffles.details.update', [$company, $raffle]), [
                'prize_name' => 'Cesta de café',
                'description' => 'Nova',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('company.raffles.numbers.edit', [$company, $raffle]));

        $this->assertSame('Cesta de café', $raffle->fresh()->prize_name);
        $this->assertSame('Nova', $raffle->fresh()->description);
    }

    public function testShowsTheLockedPrizeAsAFormError(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->active()->for($company)->create(['prize_name' => 'Cesta']);

        $this->actingAs($user)
            ->patch(route('company.raffles.details.update', [$company, $raffle]), ['prize_name' => 'Carro'])
            ->assertSessionHasErrors(['prize_name' => 'Este campo não pode mais ser alterado depois que o sorteio é publicado.']);

        $this->assertSame('Cesta', $raffle->fresh()->prize_name);
    }

    public function testStillChangesTheDescriptionOfAPublishedRaffle(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->active()->for($company)->create(['prize_name' => 'Cesta', 'description' => 'Antiga']);

        $this->actingAs($user)
            ->patch(route('company.raffles.details.update', [$company, $raffle]), [
                'prize_name' => 'Cesta',
                'description' => 'Nova',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Nova', $raffle->fresh()->description);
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

        $this->assertSame(1, $company->raffles()->count());
    }

    #[DataProvider('endpointsWithARaffleInTheUrl')]
    public function testDoesNotReachTheRaffleOfAnotherCompany(string $endpoint): void
    {
        [$user, $company] = $this->memberWithCompany();
        $foreign = Raffle::factory()->create(['prize_name' => 'Cesta']);

        $this->sendRequest($endpoint, $company, $foreign, $user)->assertNotFound();

        $this->assertSame('Cesta', $foreign->fresh()->prize_name);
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
     * Call an endpoint as the given user, or as a guest when no user is given.
     */
    private function sendRequest(string $endpoint, Company $company, Raffle $raffle, ?User $user = null): TestResponse
    {
        if ($user !== null) {
            $this->actingAs($user);
        }

        $input = ['prize_name' => 'Novo prêmio'];

        return match ($endpoint) {
            'create' => $this->get(route('company.raffles.create', $company)),
            'store' => $this->post(route('company.raffles.store', $company), $input),
            'edit' => $this->get(route('company.raffles.details.edit', [$company, $raffle])),
            'update' => $this->patch(route('company.raffles.details.update', [$company, $raffle]), $input),
        };
    }
}
