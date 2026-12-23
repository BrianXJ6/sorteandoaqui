<?php

namespace Tests\Feature\Raffles;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RaffleRulesControllerTest extends TestCase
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
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'expiry missing' => [['reservation_expiry_hours' => ''], 'reservation_expiry_hours'],
            'expiry below one hour' => [['reservation_expiry_hours' => '0'], 'reservation_expiry_hours'],
            'expiry above 48 hours' => [['reservation_expiry_hours' => '49'], 'reservation_expiry_hours'],
            'expiry that is not a number' => [['reservation_expiry_hours' => 'uma'], 'reservation_expiry_hours'],
            'expiry with decimals' => [['reservation_expiry_hours' => '1.5'], 'reservation_expiry_hours'],
            'limit missing' => [['max_simultaneous_reservations' => ''], 'max_simultaneous_reservations'],
            'limit of zero' => [['max_simultaneous_reservations' => '0'], 'max_simultaneous_reservations'],
            'limit that is not a number' => [['max_simultaneous_reservations' => 'dez'], 'max_simultaneous_reservations'],
            'date in another format' => [['expected_draw_date' => '15/03/2027'], 'expected_draw_date'],
            'date in the past' => [['expected_draw_date' => '2027-01-14'], 'expected_draw_date'],
            'date that does not exist' => [['expected_draw_date' => '2027-02-30'], 'expected_draw_date'],
        ];
    }

    public function testShowsTheThirdStepWithTheCurrentRules(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create([
            'total_numbers' => 50,
            'reservation_expiry_hours' => 6,
            'max_simultaneous_reservations' => 4,
            'expected_draw_date' => '2027-03-10',
        ]);

        $this->actingAs($user)
            ->get(route('company.raffles.rules.edit', [$company, $raffle]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/rules')
                ->where('raffle.total_numbers', 50)
                ->where('raffle.reservation_expiry_hours', 6)
                ->where('raffle.max_simultaneous_reservations', 4)
                ->where('raffle.expected_draw_date', '2027-03-10')
                ->where('limits.min_expiry_hours', 1)
                ->where('limits.max_expiry_hours', 48));
    }

    public function testShowsTheDefaultRulesOfANewDraft(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->firstStepOnly()->for($company)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.rules.edit', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffle.reservation_expiry_hours', 1)
                ->where('raffle.max_simultaneous_reservations', 10)
                ->where('raffle.expected_draw_date', null));
    }

    public function testSavesTheRules(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create(['total_numbers' => 50]);

        $this->actingAs($user)
            ->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload([
                'reservation_expiry_hours' => '24',
                'max_simultaneous_reservations' => '5',
                'expected_draw_date' => '2027-03-10',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('company.raffles.show', [$company, $raffle]));

        $fresh = $raffle->fresh();
        $this->assertSame(24, $fresh->reservation_expiry_hours);
        $this->assertSame(5, $fresh->max_simultaneous_reservations);
        $this->assertSame('2027-03-10', $fresh->expected_draw_date->toDateString());
    }

    public function testAcceptsTheExpectedDateOfToday(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($user)
            ->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload(['expected_draw_date' => '2027-01-15']))
            ->assertSessionHasNoErrors();

        $this->assertSame('2027-01-15', $raffle->fresh()->expected_draw_date->toDateString());
    }

    public function testClearsTheExpectedDateWhenItIsLeftEmpty(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create(['expected_draw_date' => '2027-03-10']);

        $this->actingAs($user)
            ->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload(['expected_draw_date' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull($raffle->fresh()->expected_draw_date);
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputAndChangesNothing(array $overrides, string $field): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($user)
            ->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload($overrides))
            ->assertSessionHasErrors($field);

        $this->assertSame(1, $raffle->fresh()->reservation_expiry_hours);
        $this->assertSame(10, $raffle->fresh()->max_simultaneous_reservations);
    }

    public function testShowsALimitAboveTheQuantityOfNumbersAsAFormError(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create(['total_numbers' => 10]);

        $this->actingAs($user)
            ->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload(['max_simultaneous_reservations' => '11']))
            ->assertSessionHasErrors(['max_simultaneous_reservations' => 'O limite de reservas não pode ser maior que a quantidade de números do sorteio.']);
    }

    public function testAsksForTheNumbersFirstWhenTheSecondStepWasSkipped(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->firstStepOnly()->for($company)->create();

        $this->actingAs($user)
            ->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload())
            ->assertSessionHasErrors('max_simultaneous_reservations');
    }

    public function testStillChangesTheRulesOfAPublishedRaffle(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->active()->for($company)->create(['total_numbers' => 10]);

        $this->actingAs($user)
            ->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload(['reservation_expiry_hours' => '48']))
            ->assertSessionHasNoErrors();

        $this->assertSame(48, $raffle->fresh()->reservation_expiry_hours);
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

        $this->assertSame(1, $raffle->fresh()->reservation_expiry_hours);
    }

    #[DataProvider('endpoints')]
    public function testDoesNotReachTheRaffleOfAnotherCompany(string $endpoint): void
    {
        [$user, $company] = $this->memberWithCompany();
        $foreign = Raffle::factory()->create();

        $this->sendRequest($endpoint, $company, $foreign, $user)->assertNotFound();

        $this->assertSame(1, $foreign->fresh()->reservation_expiry_hours);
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
            'reservation_expiry_hours' => '12',
            'max_simultaneous_reservations' => '5',
            'expected_draw_date' => '',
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
            'edit' => $this->get(route('company.raffles.rules.edit', [$company, $raffle])),
            'update' => $this->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload()),
        };
    }

    public function testTheOrganizerChoosesWhetherTheRaffleAppearsInTheShowcase(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create(['total_numbers' => 50]);

        $this->actingAs($user)
            ->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload(['is_listed' => '0']))
            ->assertSessionHasNoErrors();
        $this->assertFalse($raffle->fresh()->is_listed);

        $this->actingAs($user)
            ->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload(['is_listed' => '1']))
            ->assertSessionHasNoErrors();
        $this->assertTrue($raffle->fresh()->is_listed);
    }

    public function testTheChoiceCanStillBeChangedAfterThePublication(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->active()->for($company)->create(['total_numbers' => 10]);

        $this->actingAs($user)
            ->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload(['is_listed' => '0']))
            ->assertSessionHasNoErrors();

        $this->assertFalse($raffle->fresh()->is_listed);
    }

    public function testKeepsTheChoiceWhenTheFieldIsNotSent(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create(['total_numbers' => 50, 'is_listed' => false]);

        $this->actingAs($user)
            ->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertFalse($raffle->fresh()->is_listed);
    }

    public function testRejectsAChoiceThatIsNotYesOrNo(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create(['total_numbers' => 50]);

        $this->actingAs($user)
            ->patch(route('company.raffles.rules.update', [$company, $raffle]), $this->payload(['is_listed' => 'talvez']))
            ->assertSessionHasErrors('is_listed');

        $this->assertTrue($raffle->fresh()->is_listed);
    }

    public function testTheSecondStepShowsTheCurrentChoice(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->for($company)->create(['total_numbers' => 50, 'is_listed' => false]);

        $this->actingAs($user)
            ->get(route('company.raffles.rules.edit', [$company, $raffle]))
            ->assertInertia(fn ($page) => $page->where('raffle.is_listed', false));
    }
}
