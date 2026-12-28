<?php

namespace Tests\Feature\Actions\Payments;

use App\Actions\Payments\ConfirmActivationPaymentAction;
use App\Enums\Payments\ActivationChargeStatus;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Exceptions\Payments\PaymentGatewayUnavailable;
use App\Models\ActivationCharge;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConfirmActivationPaymentActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.mercadopago.base_url' => 'https://gateway.test',
            'services.mercadopago.access_token' => 'TEST-token',
        ]);
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
    }

    /**
     * Make the gateway answer for a payment with the given status, reference and amount in reais.
     */
    private function gatewayAnswers(ActivationCharge $charge, string $status, ?string $reference = null, ?float $amount = null): void
    {
        Http::fake(['gateway.test/v1/payments/'.$charge->gateway_payment_id => Http::response([
            'id' => (int) $charge->gateway_payment_id,
            'status' => $status,
            'transaction_amount' => $amount ?? $charge->amount_cents / 100,
            'external_reference' => $reference ?? $charge->reference,
        ])]);
    }

    public function testAnApprovedPaymentPaysTheChargeAndPublishesTheRaffle(): void
    {
        [$raffle, $charge] = $this->pendingCharge();
        $this->gatewayAnswers($charge, 'approved');

        $result = $this->confirm($charge);

        $this->assertTrue($result->is($charge));
        $this->assertSame(ActivationChargeStatus::Paid, $charge->fresh()->status);
        $this->assertSame('2027-01-15 12:00:00', $charge->fresh()->paid_at->toDateTimeString());
        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
        $this->assertSame('2027-01-15 12:00:00', $raffle->fresh()->published_at->toDateTimeString());
    }

    public function testRunningItAgainChangesNothingAndDoesNotAskTheGatewayAgain(): void
    {
        [$raffle, $charge] = $this->pendingCharge();
        $this->gatewayAnswers($charge, 'approved');
        $this->confirm($charge);
        $this->travelTo(Carbon::parse('2027-01-15 13:00:00'));

        $this->confirm($charge);

        Http::assertSentCount(1);
        $this->assertSame('2027-01-15 12:00:00', $charge->fresh()->paid_at->toDateTimeString());
        $this->assertSame('2027-01-15 12:00:00', $raffle->fresh()->published_at->toDateTimeString());
    }

    public function testAJobThatLostTheRaceToAnotherOneDoesNotPayOrPublishTwice(): void
    {
        [$raffle, $charge] = $this->pendingCharge();
        Http::fake(['gateway.test/v1/payments/'.$charge->gateway_payment_id => function () use ($charge) {
            ActivationCharge::query()->whereKey($charge->id)->update([
                'status' => ActivationChargeStatus::Paid,
                'paid_at' => Carbon::parse('2027-01-15 11:59:00'),
            ]);

            return Http::response([
                'id' => (int) $charge->gateway_payment_id,
                'status' => 'approved',
                'transaction_amount' => $charge->amount_cents / 100,
                'external_reference' => $charge->reference,
            ]);
        }]);

        $this->confirm($charge);

        $this->assertSame('2027-01-15 11:59:00', $charge->fresh()->paid_at->toDateTimeString());
        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
    }

    public function testIgnoresAPaymentThatIsNotOneOfOurs(): void
    {
        Http::fake();

        $this->assertNull(app(ConfirmActivationPaymentAction::class)->handle('424242'));

        Http::assertNothingSent();
    }

    public function testNeverTrustsAPaymentWithAnotherAmount(): void
    {
        [$raffle, $charge] = $this->pendingCharge();
        $this->gatewayAnswers($charge, 'approved', amount: 1.0);

        $this->confirm($charge);

        $this->assertSame(ActivationChargeStatus::Pending, $charge->fresh()->status);
        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
    }

    public function testNeverTrustsAPaymentWithAnotherReference(): void
    {
        [$raffle, $charge] = $this->pendingCharge();
        $this->gatewayAnswers($charge, 'approved', reference: 'someone-elses-reference');

        $this->confirm($charge);

        $this->assertSame(ActivationChargeStatus::Pending, $charge->fresh()->status);
        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
    }

    public function testAPaymentThatIsStillPendingChangesNothing(): void
    {
        [$raffle, $charge] = $this->pendingCharge();

        foreach (['pending', 'in_process', 'authorized'] as $status) {
            $this->gatewayAnswers($charge, $status);

            $this->confirm($charge);

            $this->assertSame(ActivationChargeStatus::Pending, $charge->fresh()->status, $status);
        }

        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
    }

    public function testACancelledOrRefusedPaymentClosesTheChargeAsCancelled(): void
    {
        foreach (['cancelled', 'rejected'] as $status) {
            [, $charge] = $this->pendingCharge();
            $this->gatewayAnswers($charge, $status);

            $this->confirm($charge);

            $this->assertSame(ActivationChargeStatus::Cancelled, $charge->fresh()->status, $status);
        }
    }

    public function testAPixThatWentPastItsTimeClosesTheChargeAsExpired(): void
    {
        [, $charge] = $this->pendingCharge();
        $this->gatewayAnswers($charge, 'cancelled');
        $this->travelTo($charge->expires_at->copy()->addMinute());

        $this->confirm($charge);

        $this->assertSame(ActivationChargeStatus::Expired, $charge->fresh()->status);
    }

    public function testAPixPastItsTimeThatTheGatewayStillCallsPendingIsAlsoClosed(): void
    {
        [, $charge] = $this->pendingCharge();
        $this->gatewayAnswers($charge, 'pending');
        $this->travelTo($charge->expires_at->copy()->addMinute());

        $this->confirm($charge);

        $this->assertSame(ActivationChargeStatus::Expired, $charge->fresh()->status);
    }

    public function testAPaymentThatArrivesAfterTheChargeWasCancelledStillCounts(): void
    {
        [$raffle, $charge] = $this->pendingCharge(['status' => ActivationChargeStatus::Cancelled]);
        $this->gatewayAnswers($charge, 'approved');

        $this->confirm($charge);

        $this->assertSame(ActivationChargeStatus::Paid, $charge->fresh()->status);
        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testKeepsThePaymentWhenTheFeeBecameBiggerAndTheRaffleCannotBePublishedYet(): void
    {
        [$raffle, $charge] = $this->pendingCharge();
        $raffle->forceFill(['total_numbers' => 5_000])->save();
        $this->gatewayAnswers($charge, 'approved');

        $this->confirm($charge);

        $this->assertSame(ActivationChargeStatus::Paid, $charge->fresh()->status);
        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
    }

    public function testKeepsThePaymentWhenTheCompanyLostItsReceivingAccount(): void
    {
        [$raffle, $charge] = $this->pendingCharge();
        ReceivingAccount::query()->where('company_id', $raffle->company_id)->delete();
        $this->gatewayAnswers($charge, 'approved');

        $this->confirm($charge);

        $this->assertSame(ActivationChargeStatus::Paid, $charge->fresh()->status);
        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
    }

    public function testAFailureOfTheGatewayIsThrownSoTheJobTriesAgain(): void
    {
        [$raffle, $charge] = $this->pendingCharge();
        Http::fake(['gateway.test/*' => Http::response('', 503)]);

        try {
            $this->confirm($charge);
            $this->fail('The failure should be thrown.');
        } catch (PaymentGatewayUnavailable) {
            $this->assertSame(ActivationChargeStatus::Pending, $charge->fresh()->status);
            $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
        }
    }

    /**
     * Run the action under test for the payment of a charge.
     */
    private function confirm(ActivationCharge $charge): ?ActivationCharge
    {
        return app(ConfirmActivationPaymentAction::class)->handle($charge->gateway_payment_id);
    }

    /**
     * Create a Basic draft that has a receiving account and a pending charge of its fee, R$ 100.
     *
     * @param array<string, mixed> $chargeAttributes
     *
     * @return array{Raffle, ActivationCharge}
     */
    private function pendingCharge(array $chargeAttributes = []): array
    {
        $company = Company::factory()->create();
        ReceivingAccount::factory()->default()->for($company)->create();
        $raffle = Raffle::factory()->for($company)->create([
            'tier' => RaffleTier::Basic,
            'total_numbers' => 200,
            'number_price_cents' => 200,
        ]);
        $charge = ActivationCharge::factory()->for($raffle)->create($chargeAttributes + ['amount_cents' => 10_000]);

        return [$raffle, $charge];
    }
}
