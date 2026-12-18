<?php

namespace Tests\Feature\Models;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RaffleTest extends TestCase
{
    use RefreshDatabase;

    public function testStartsAsADraftWithTheDefaultReservationRules(): void
    {
        $raffle = Company::factory()->create()->raffles()->create(['prize_name' => 'Cesta de café']);

        $this->assertSame(RaffleStatus::Draft, $raffle->status);
        $this->assertSame(Raffle::DEFAULT_RESERVATION_EXPIRY_HOURS, $raffle->reservation_expiry_hours);
        $this->assertSame(Raffle::DEFAULT_MAX_SIMULTANEOUS_RESERVATIONS, $raffle->max_simultaneous_reservations);
    }

    public function testKeepsTheDatabaseDefaultsEqualToTheModelOnes(): void
    {
        $id = Company::factory()->create()->raffles()->create(['prize_name' => 'Cesta de café'])->id;

        $stored = Raffle::query()->findOrFail($id);

        $this->assertSame(RaffleStatus::Draft, $stored->status);
        $this->assertSame(Raffle::DEFAULT_RESERVATION_EXPIRY_HOURS, $stored->reservation_expiry_hours);
        $this->assertSame(Raffle::DEFAULT_MAX_SIMULTANEOUS_RESERVATIONS, $stored->max_simultaneous_reservations);
    }

    public function testCastsTheStoredAttributes(): void
    {
        $raffle = Raffle::factory()->active()->create(['expected_draw_date' => '2027-02-01'])->fresh();

        $this->assertSame(RaffleStatus::Active, $raffle->status);
        $this->assertSame(RaffleModality::FixedNumbers, $raffle->modality);
        $this->assertSame(RaffleTier::Free, $raffle->tier);
        $this->assertSame('2027-02-01', $raffle->expected_draw_date->toDateString());
        $this->assertNotNull($raffle->published_at);
    }

    public function testAllowsADraftWithOnlyTheFirstStepFilled(): void
    {
        $raffle = Raffle::factory()->firstStepOnly()->create()->fresh();

        $this->assertNull($raffle->modality);
        $this->assertNull($raffle->total_numbers);
        $this->assertNull($raffle->number_price_cents);
        $this->assertNull($raffle->tier);
    }

    public function testBelongsToItsCompanyAndOptionallyToAReceivingAccount(): void
    {
        $company = Company::factory()->create();
        $account = ReceivingAccount::factory()->for($company)->default()->create();
        $raffle = Raffle::factory()->for($company)->create(['receiving_account_id' => $account->id]);

        $this->assertTrue($raffle->company->is($company));
        $this->assertTrue($raffle->receivingAccount->is($account));
        $this->assertTrue($company->raffles->first()->is($raffle));
    }

    public function testDeletesTheRafflesWhenTheCompanyIsDeleted(): void
    {
        $raffle = Raffle::factory()->create();

        Company::findOrFail($raffle->company_id)->delete();

        $this->assertDatabaseMissing('raffles', ['id' => $raffle->id]);
    }

    public function testDoesNotAllowDeletingAReceivingAccountThatARaffleUses(): void
    {
        $account = ReceivingAccount::factory()->default()->create();
        Raffle::factory()->for($account->company)->create(['receiving_account_id' => $account->id]);

        $this->expectException(QueryException::class);

        $account->delete();
    }

    public function testNumbersGoFromZeroToTheTotalMinusOne(): void
    {
        $raffle = Raffle::factory()->make(['total_numbers' => 100]);

        $this->assertSame(0, Raffle::FIRST_NUMBER);
        $this->assertSame(99, $raffle->lastNumber());
    }

    public function testHasNoLastNumberWhileTheQuantityIsNotSet(): void
    {
        $this->assertNull(Raffle::factory()->firstStepOnly()->make()->lastNumber());
    }

    public function testWritesTheNumbersPaddedToTheWidthOfTheLastOne(): void
    {
        $this->assertSame('7', Raffle::factory()->make(['total_numbers' => 10])->formatNumber(7));
        $this->assertSame('07', Raffle::factory()->make(['total_numbers' => 100])->formatNumber(7));
        $this->assertSame('99', Raffle::factory()->make(['total_numbers' => 100])->formatNumber(99));
        $this->assertSame('007', Raffle::factory()->make(['total_numbers' => 101])->formatNumber(7));
        $this->assertSame('007', Raffle::factory()->make(['total_numbers' => 1_000])->formatNumber(7));
        $this->assertSame('09999', Raffle::factory()->make(['total_numbers' => 100_000])->formatNumber(9_999));
    }
}
