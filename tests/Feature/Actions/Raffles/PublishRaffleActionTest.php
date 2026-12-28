<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\PublishRaffleAction;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Exceptions\Raffles\ActivationFeeRequired;
use App\Exceptions\Raffles\FreeRaffleAlreadyActive;
use App\Exceptions\Raffles\FreeRaffleMonthlyLimitReached;
use App\Exceptions\Raffles\MinimumProfileIncomplete;
use App\Exceptions\Raffles\RaffleAlreadyPublished;
use App\Exceptions\Raffles\RaffleIncomplete;
use App\Models\ActivationCharge;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PublishRaffleActionTest extends TestCase
{
    use RefreshDatabase;

    public function testPublishesACompleteFreeDraft(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = $this->draftWithAnAccount();

        $result = $this->publish($raffle);

        $fresh = $raffle->fresh();
        $this->assertTrue($result->is($raffle));
        $this->assertSame(RaffleStatus::Active, $fresh->status);
        $this->assertSame('2027-01-15 12:00:00', $fresh->published_at->toDateTimeString());
    }

    public function testSendsTheMoneyToTheDefaultAccountWhenTheDraftHasNone(): void
    {
        $raffle = $this->draftWithAnAccount();
        $default = $raffle->company->receivingAccounts()->where('is_default', true)->firstOrFail();

        $this->publish($raffle);

        $this->assertSame($default->id, $raffle->fresh()->receiving_account_id);
    }

    public function testKeepsTheAccountThatWasChosenForTheRaffle(): void
    {
        $raffle = $this->draftWithAnAccount();
        $chosen = ReceivingAccount::factory()->for($raffle->company)->create();
        $raffle->update(['receiving_account_id' => $chosen->id]);

        $this->publish($raffle);

        $this->assertSame($chosen->id, $raffle->fresh()->receiving_account_id);
    }

    public function testRejectsARaffleThatIsAlreadyPublished(): void
    {
        $raffle = $this->draftWithAnAccount();
        $this->publish($raffle);

        $this->expectException(RaffleAlreadyPublished::class);

        $this->publish($raffle->fresh());
    }

    public function testSeesThatTheRaffleWasPublishedByAConcurrentRequest(): void
    {
        $raffle = $this->draftWithAnAccount();
        Raffle::query()->whereKey($raffle->id)->update(['status' => 'active']);

        $this->expectException(RaffleAlreadyPublished::class);

        $this->publish($raffle);
    }

    public function testRejectsADraftWithoutTheNumbers(): void
    {
        $company = $this->companyWithAnAccount();
        $raffle = Raffle::factory()->firstStepOnly()->for($company)->create();

        try {
            $this->publish($raffle);

            $this->fail('A draft without numbers was published.');
        } catch (RaffleIncomplete $exception) {
            $this->assertSame('total_numbers', $exception->field());
        }

        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
    }

    public function testRejectsACompanyWithoutAReceivingAccount(): void
    {
        $raffle = Raffle::factory()->create();

        try {
            $this->publish($raffle);

            $this->fail('A raffle of a company without a receiving account was published.');
        } catch (MinimumProfileIncomplete $exception) {
            $this->assertSame('receiving_account_id', $exception->field());
        }

        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
    }

    public function testRejectsARaffleThatNeedsTheActivationFee(): void
    {
        $company = $this->companyWithAnAccount();
        $raffle = Raffle::factory()->for($company)->create([
            'modality' => RaffleModality::RandomQuotas,
            'total_numbers' => 200,
            'number_price_cents' => 200,
            'tier' => RaffleTier::Basic,
        ]);

        $this->expectException(ActivationFeeRequired::class);

        $this->publish($raffle);
    }

    public function testPublishesAPaidRaffleOnceACoveringChargeWasPaid(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = $this->paidDraft();
        ActivationCharge::factory()->paid()->for($raffle)->create(['amount_cents' => 10_000]);

        $this->publish($raffle);

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
        $this->assertSame('2027-01-15 12:00:00', $raffle->fresh()->published_at->toDateTimeString());
    }

    public function testAPaidRaffleDoesNotCountAgainstTheLimitsOfTheFreeTier(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = $this->paidDraft();
        ActivationCharge::factory()->paid()->for($raffle)->create(['amount_cents' => 10_000]);
        $this->publishedFreeRaffles($raffle->company, 3, '2027-01-10 12:00:00');

        $this->publish($raffle);

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testACoveringPaymentIsNeededNotJustAnyCharge(): void
    {
        $raffle = $this->paidDraft();
        $raffle->forceFill(['total_numbers' => 5_000])->save();
        $other = $this->paidDraft();

        ActivationCharge::factory()->for($raffle)->create(['amount_cents' => 25_000]);
        ActivationCharge::factory()->cancelled()->for($raffle)->create(['amount_cents' => 25_000]);
        ActivationCharge::factory()->expired()->for($raffle)->create(['amount_cents' => 25_000]);
        ActivationCharge::factory()->paid()->for($raffle)->create(['amount_cents' => 10_000]);
        ActivationCharge::factory()->paid()->for($other)->create(['amount_cents' => 25_000]);

        $this->expectException(ActivationFeeRequired::class);

        $this->publish($raffle);
    }

    public function testAPaymentOfExactlyTheFeeCoversItAndOneCentLessDoesNot(): void
    {
        $covered = $this->paidDraft();
        ActivationCharge::factory()->paid()->for($covered)->create(['amount_cents' => 10_000]);
        $short = $this->paidDraft();
        ActivationCharge::factory()->paid()->for($short)->create(['amount_cents' => 9_999]);

        $this->publish($covered);
        $this->assertSame(RaffleStatus::Active, $covered->fresh()->status);

        $this->expectException(ActivationFeeRequired::class);

        $this->publish($short);
    }

    public function testRejectsTheFourthFreeRaffleOfTheMonth(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $company = $this->companyWithAnAccount();
        $this->publishedFreeRaffles($company, 3, '2027-01-02 09:00:00');
        $raffle = Raffle::factory()->for($company)->create();

        try {
            $this->publish($raffle);

            $this->fail('The fourth Free raffle of the month was published.');
        } catch (FreeRaffleMonthlyLimitReached $exception) {
            $this->assertStringContainsString('3', $exception->getMessage());
        }

        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
    }

    public function testRejectsASecondFreeRaffleWhileOneIsPublished(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $company = $this->companyWithAnAccount();
        $this->publishedFreeRaffles($company, 1, '2026-12-10 09:00:00');
        $raffle = Raffle::factory()->for($company)->create();

        $this->expectException(FreeRaffleAlreadyActive::class);

        $this->publish($raffle);
    }

    public function testDoesNotCountTheFreeRafflesOfAnotherCompany(): void
    {
        $other = $this->companyWithAnAccount();
        $this->publishedFreeRaffles($other, 3, now()->toDateTimeString());
        $raffle = Raffle::factory()->for($this->companyWithAnAccount())->create();

        $this->publish($raffle);

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testDoesNotCountThePublishedRafflesThatAreNotFree(): void
    {
        $company = $this->companyWithAnAccount();
        Raffle::factory()->active()->for($company)->create(['tier' => RaffleTier::Basic]);
        $raffle = Raffle::factory()->for($company)->create();

        $this->publish($raffle);

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testCountsTheMonthOnTheBrazilianCalendarAtTheEndOfTheMonth(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 23:45:00'));
        $company = $this->companyWithAnAccount();
        $this->publishedFreeRaffles($company, 3, '2026-12-31 23:30:00');

        $this->expectException(FreeRaffleMonthlyLimitReached::class);

        $this->publish(Raffle::factory()->for($company)->create());
    }

    public function testStartsANewMonthAtMidnightOfTheBrazilianTimezone(): void
    {
        // 23:30 in Recife on December 31st is already January 1st in UTC, so a UTC calendar would
        // count these raffles in the new month and block this one with the monthly limit.
        $this->travelTo(Carbon::parse('2027-01-01 00:30:00'));
        $company = $this->companyWithAnAccount();
        $this->publishedFreeRaffles($company, 3, '2026-12-31 23:30:00');

        $this->expectException(FreeRaffleAlreadyActive::class);

        $this->publish(Raffle::factory()->for($company)->create());
    }

    /**
     * Publish the raffle with the action under test.
     */
    private function publish(Raffle $raffle): Raffle
    {
        return app(PublishRaffleAction::class)->handle($raffle);
    }

    /**
     * Create a company that already has its default receiving account.
     */
    private function companyWithAnAccount(): Company
    {
        $company = Company::factory()->create();
        ReceivingAccount::factory()->for($company)->default()->create();

        return $company;
    }

    /**
     * Create a complete Free draft of a company that has a receiving account.
     */
    private function draftWithAnAccount(): Raffle
    {
        return Raffle::factory()->for($this->companyWithAnAccount())->create();
    }

    /**
     * Create a draft of the Basic tier with a receiving account, R$ 400 of potential revenue, so the fee is R$ 100.
     */
    private function paidDraft(): Raffle
    {
        return Raffle::factory()->for($this->companyWithAnAccount())->create([
            'tier' => RaffleTier::Basic,
            'total_numbers' => 200,
            'number_price_cents' => 200,
        ]);
    }

    /**
     * Create Free raffles of the company that were published at the given moment.
     */
    private function publishedFreeRaffles(Company $company, int $count, string $publishedAt): void
    {
        Raffle::factory()->active()->count($count)->for($company)->create(['published_at' => Carbon::parse($publishedAt)]);
    }
}
