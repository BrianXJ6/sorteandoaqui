<?php

namespace Tests\Feature\Raffles;

use App\Enums\Raffles\BonusReveal;
use App\Enums\Raffles\RaffleTier;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\RafflePrize;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RafflePrizesControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testShowsTheFormWithWhatWasSavedAndTheRangeOfNumbers(): void
    {
        [$user, $company, $raffle] = $this->basicDraft();
        RafflePrize::factory()->for($raffle)->bonus(7)->create(['name' => 'Vale-compras']);
        RafflePrize::factory()->for($raffle)->ranking(1)->create(['name' => 'Churrasqueira']);

        $this->actingAs($user)
            ->get(route('company.raffles.prizes.edit', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/prizes')
                ->where('raffle.allowed', true)
                ->where('raffle.is_draft', true)
                ->where('raffle.first_number', '000')
                ->where('raffle.last_number', '199')
                ->where('raffle.bonus_reveal', 'immediate')
                ->where('bonus', [['number' => '007', 'name' => 'Vale-compras']])
                ->where('ranking', ['Churrasqueira'])
                ->where('limits', ['bonus' => 20, 'ranking' => 3])
                ->has('reveals', 2));
    }

    public function testAFreeRaffleIsToldItHasNoExtraPrizes(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->for($member->company)->create();

        $this->actingAs($member->user)
            ->get(route('company.raffles.prizes.edit', [$member->company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.allowed', false));
    }

    public function testSavesTheFormIgnoringTheBlankRowsAndKeepingTheOrder(): void
    {
        [$user, $company, $raffle] = $this->basicDraft();

        $this->actingAs($user)
            ->patch(route('company.raffles.prizes.update', [$company, $raffle]), [
                'bonus_reveal' => 'at_close',
                'bonus' => [
                    ['number' => '007', 'name' => '  Vale-compras '],
                    ['number' => '', 'name' => ''],
                    ['number' => '150', 'name' => 'Fone'],
                ],
                'ranking' => ['Churrasqueira', '', 'Cafeteira'],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('company.raffles.show', [$company, $raffle]));

        $this->assertSame([7, 150], $raffle->extraPrizes()->whereNotNull('number')->orderBy('number')->pluck('number')->all());
        $this->assertSame('Vale-compras', $raffle->extraPrizes()->where('number', 7)->value('name'));
        $this->assertSame(['Churrasqueira', 'Cafeteira'], $raffle->extraPrizes()->whereNotNull('position')->orderBy('position')->pluck('name')->all());
        $this->assertSame(BonusReveal::AtClose, $raffle->fresh()->bonus_reveal);
    }

    public function testRefusesABadNumberAMissingNameAndAMissingReveal(): void
    {
        [$user, $company, $raffle] = $this->basicDraft();
        $url = route('company.raffles.prizes.update', [$company, $raffle]);

        $this->actingAs($user)->patch($url, ['bonus_reveal' => 'immediate', 'bonus' => [['number' => 'abc', 'name' => 'X']]])->assertSessionHasErrors('bonus.0.number');
        $this->actingAs($user)->patch($url, ['bonus_reveal' => 'immediate', 'bonus' => [['number' => '5', 'name' => '']]])->assertSessionHasErrors('bonus.0.name');
        $this->actingAs($user)->patch($url, ['bonus_reveal' => 'immediate', 'bonus' => [['number' => '', 'name' => 'Sem número']]])->assertSessionHasErrors('bonus.0.number');
        $this->actingAs($user)->patch($url, ['bonus' => []])->assertSessionHasErrors('bonus_reveal');
        $this->actingAs($user)->patch($url, ['bonus_reveal' => 'sometime'])->assertSessionHasErrors('bonus_reveal');
        $this->actingAs($user)->patch($url, ['bonus_reveal' => 'immediate', 'ranking' => [str_repeat('a', 121)]])->assertSessionHasErrors('ranking.0');

        $this->assertSame(0, $raffle->extraPrizes()->count());
    }

    public function testShowsTheRulesOfTheRaffleAsErrorsOnTheField(): void
    {
        [$user, $company, $raffle] = $this->basicDraft();
        $url = route('company.raffles.prizes.update', [$company, $raffle]);

        $this->actingAs($user)->patch($url, ['bonus_reveal' => 'immediate', 'bonus' => [['number' => '200', 'name' => 'Fora']]])->assertSessionHasErrors('bonus');
        $this->actingAs($user)->patch($url, ['bonus_reveal' => 'immediate', 'bonus' => [['number' => '5', 'name' => 'A'], ['number' => '005', 'name' => 'B']]])
            ->assertSessionHasErrors(['bonus' => 'Cada número só pode ser cota premiada uma vez.']);
    }

    public function testAFreeRaffleCannotSaveExtraPrizes(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->for($member->company)->create();

        $this->actingAs($member->user)
            ->patch(route('company.raffles.prizes.update', [$member->company, $raffle]), ['bonus_reveal' => 'immediate', 'bonus' => [['number' => '1', 'name' => 'X']]])
            ->assertSessionHasErrors('raffle');
    }

    public function testAPublishedRaffleCannotChangeItsPrizesButStillShowsThem(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->active()->for($member->company)->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);
        RafflePrize::factory()->for($raffle)->bonus(7)->create(['name' => 'Vale']);

        $this->actingAs($member->user)
            ->patch(route('company.raffles.prizes.update', [$member->company, $raffle]), ['bonus_reveal' => 'immediate', 'bonus' => []])
            ->assertSessionHasErrors('prizes');
        $this->actingAs($member->user)
            ->get(route('company.raffles.prizes.edit', [$member->company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.is_draft', false)->where('bonus', [['number' => '007', 'name' => 'Vale']]));

        $this->assertSame(1, $raffle->extraPrizes()->count());
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $raffle = Raffle::factory()->create();

        $this->get(route('company.raffles.prizes.edit', [$raffle->company, $raffle]))->assertRedirect(route('login'));
        $this->patch(route('company.raffles.prizes.update', [$raffle->company, $raffle]), [])->assertRedirect(route('login'));
    }

    public function testHidesTheRaffleFromAUserWhoDoesNotBelongToTheCompany(): void
    {
        [, $company, $raffle] = $this->basicDraft();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get(route('company.raffles.prizes.edit', [$company, $raffle]))->assertNotFound();
        $this->actingAs($stranger)->patch(route('company.raffles.prizes.update', [$company, $raffle]), ['bonus_reveal' => 'immediate'])->assertNotFound();
    }

    public function testDoesNotReachTheRaffleOfAnotherCompany(): void
    {
        [$user, $company] = $this->basicDraft();
        $foreign = Raffle::factory()->create();

        $this->actingAs($user)->get(route('company.raffles.prizes.edit', [$company, $foreign]))->assertNotFound();
    }

    /**
     * Create a draft of the Basic tier with 200 numbers, from 0 to 199, and a member of its company.
     *
     * @return array{User, Company, Raffle}
     */
    private function basicDraft(): array
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->for($member->company)->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);

        return [$member->user, $member->company, $raffle];
    }
}
