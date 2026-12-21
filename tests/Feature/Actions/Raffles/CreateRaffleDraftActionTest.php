<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\CreateRaffleDraftAction;
use App\DTOs\Raffles\RaffleDetailsDto;
use App\Enums\Raffles\RaffleStatus;
use App\Models\Company;
use App\Models\ReceivingAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateRaffleDraftActionTest extends TestCase
{
    use RefreshDatabase;

    public function testStartsADraftWithOnlyThePrizeAndTheDescription(): void
    {
        $company = Company::factory()->create();

        $raffle = app(CreateRaffleDraftAction::class)->handle($company, new RaffleDetailsDto('Cesta de café', 'Com 12 itens'));

        $this->assertTrue($raffle->company->is($company));
        $this->assertSame(RaffleStatus::Draft, $raffle->status);
        $this->assertSame('Cesta de café', $raffle->prize_name);
        $this->assertSame('Com 12 itens', $raffle->description);
        $this->assertNull($raffle->modality);
        $this->assertNull($raffle->total_numbers);
        $this->assertNull($raffle->number_price_cents);
        $this->assertNull($raffle->tier);
        $this->assertNull($raffle->published_at);
    }

    public function testAllowsARaffleWithoutDescription(): void
    {
        $raffle = app(CreateRaffleDraftAction::class)->handle(Company::factory()->create(), new RaffleDetailsDto('Cesta de café'));

        $this->assertNull($raffle->description);
    }

    public function testReceivesTheMoneyInTheDefaultAccountOfTheCompany(): void
    {
        $company = Company::factory()->create();
        ReceivingAccount::factory()->for($company)->create();
        $default = ReceivingAccount::factory()->for($company)->default()->create();

        $raffle = app(CreateRaffleDraftAction::class)->handle($company, new RaffleDetailsDto('Cesta de café'));

        $this->assertSame($default->id, $raffle->receiving_account_id);
    }

    public function testLeavesTheAccountEmptyWhenTheCompanyHasNone(): void
    {
        $raffle = app(CreateRaffleDraftAction::class)->handle(Company::factory()->create(), new RaffleDetailsDto('Cesta de café'));

        $this->assertNull($raffle->receiving_account_id);
    }

    public function testDoesNotBorrowTheDefaultAccountOfAnotherCompany(): void
    {
        ReceivingAccount::factory()->default()->create();

        $raffle = app(CreateRaffleDraftAction::class)->handle(Company::factory()->create(), new RaffleDetailsDto('Cesta de café'));

        $this->assertNull($raffle->receiving_account_id);
    }

    public function testGivesTheDraftItsPublicSlug(): void
    {
        $raffle = app(CreateRaffleDraftAction::class)->handle(Company::factory()->create(), new RaffleDetailsDto('Cesta de café'));

        $this->assertMatchesRegularExpression('/^cesta-de-cafe-[a-z0-9]{6}$/', $raffle->fresh()->slug);
    }

    public function testGivesDifferentSlugsToRafflesOfTheSamePrize(): void
    {
        $company = Company::factory()->create();

        $first = app(CreateRaffleDraftAction::class)->handle($company, new RaffleDetailsDto('Cesta'));
        $second = app(CreateRaffleDraftAction::class)->handle($company, new RaffleDetailsDto('Cesta'));

        $this->assertNotSame($first->slug, $second->slug);
    }
}
