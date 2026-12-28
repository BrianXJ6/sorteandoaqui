<?php

namespace Tests\Feature\Actions\Payments;

use App\Actions\Payments\StartActivationChargeAction;
use App\Enums\Payments\ActivationChargeStatus;
use App\Enums\Raffles\RaffleTier;
use App\Exceptions\Payments\PaymentGatewayUnavailable;
use App\Exceptions\Raffles\ActivationFeeNotRequired;
use App\Exceptions\Raffles\MinimumProfileIncomplete;
use App\Exceptions\Raffles\RaffleAlreadyPublished;
use App\Exceptions\Raffles\RaffleIncomplete;
use App\Models\ActivationCharge;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StartActivationChargeActionTest extends TestCase
{
    use RefreshDatabase;

    private int $paymentCounter = 0;

    private bool $gatewayIsDown = false;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.mercadopago.base_url' => 'https://gateway.test',
            'services.mercadopago.access_token' => 'TEST-token',
        ]);
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        Http::fake(['gateway.test/v1/payments' => function (Request $request) {
            if ($this->gatewayIsDown) {
                return Http::response('', 503);
            }

            $this->paymentCounter++;

            return Http::response([
                'id' => 9000 + $this->paymentCounter,
                'status' => 'pending',
                'transaction_amount' => $request['transaction_amount'],
                'external_reference' => $request['external_reference'],
                'date_of_expiration' => $request['date_of_expiration'],
                'point_of_interaction' => ['transaction_data' => [
                    'qr_code' => '00020126pix'.$this->paymentCounter,
                    'ticket_url' => 'https://www.mercadopago.com.br/payments/'.(9000 + $this->paymentCounter).'/ticket',
                ]],
            ], 201);
        }]);
    }

    public function testAsksForThePixOfTheFeeOfTheBandAndKeepsWhatTheGatewayAnswered(): void
    {
        $raffle = $this->paidDraft();
        $payer = User::factory()->create(['email' => 'organizer@example.com']);

        $charge = $this->start($raffle, $payer);

        $this->assertSame(10_000, $charge->amount_cents);
        $this->assertSame(ActivationChargeStatus::Pending, $charge->status);
        $this->assertSame('9001', $charge->gateway_payment_id);
        $this->assertSame('00020126pix1', $charge->qr_code);
        $this->assertSame('2027-01-16 12:00:00', $charge->expires_at->toDateTimeString());
        $this->assertTrue($charge->raffle->is($raffle));
        Http::assertSent(fn (Request $request): bool => $request['transaction_amount'] === 100.0
            && $request['payer'] === ['email' => 'organizer@example.com']
            && $request['external_reference'] === $charge->reference
            && $request->hasHeader('X-Idempotency-Key', $charge->reference));
    }

    public function testChargesTheFeeOfABiggerBand(): void
    {
        $raffle = $this->paidDraft(['tier' => RaffleTier::Advanced, 'total_numbers' => 700, 'number_price_cents' => 10_000]);

        $this->assertSame(75_000, $this->start($raffle)->amount_cents);
    }

    public function testGivesBackTheSameChargeInsteadOfAskingForASecondPix(): void
    {
        $raffle = $this->paidDraft();

        $first = $this->start($raffle);
        $second = $this->start($raffle->fresh());

        $this->assertTrue($second->is($first));
        Http::assertSentCount(1);
        $this->assertSame(1, ActivationCharge::query()->count());
    }

    public function testAsksForANewPixWhenTheNumbersChangedTheAmountAndCancelsTheOldOne(): void
    {
        $raffle = $this->paidDraft();
        $old = $this->start($raffle);
        $raffle->forceFill(['total_numbers' => 5_000, 'number_price_cents' => 200])->save();

        $new = $this->start($raffle->fresh());

        $this->assertSame(25_000, $new->amount_cents);
        $this->assertSame(ActivationChargeStatus::Cancelled, $old->fresh()->status);
        $this->assertSame(ActivationChargeStatus::Pending, $new->fresh()->status);
    }

    public function testAsksForANewPixWhenTheOldOneExpiredAndClosesIt(): void
    {
        $raffle = $this->paidDraft();
        $old = $this->start($raffle);
        $this->travelTo(Carbon::parse('2027-01-16 12:00:00'));

        $new = $this->start($raffle->fresh());

        $this->assertFalse($new->is($old));
        $this->assertSame(ActivationChargeStatus::Expired, $old->fresh()->status);
        $this->assertSame('2027-01-17 12:00:00', $new->expires_at->toDateTimeString());
    }

    public function testDoesNotTouchTheChargesThatAreNotPending(): void
    {
        $raffle = $this->paidDraft();
        $paid = ActivationCharge::factory()->paid()->for($raffle)->create();
        $cancelled = ActivationCharge::factory()->cancelled()->for($raffle)->create();

        $this->start($raffle);

        $this->assertSame(ActivationChargeStatus::Paid, $paid->fresh()->status);
        $this->assertSame(ActivationChargeStatus::Cancelled, $cancelled->fresh()->status);
    }

    public function testAFreeRaffleHasNoFeeToPay(): void
    {
        $raffle = Raffle::factory()->for($this->companyWithAnAccount())->create();

        $this->assertFails(ActivationFeeNotRequired::class, $raffle);
    }

    public function testOnlyADraftCanBeActivated(): void
    {
        $raffle = Raffle::factory()->active()->for($this->companyWithAnAccount())->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);

        $this->assertFails(RaffleAlreadyPublished::class, $raffle);
    }

    public function testNeedsTheNumbersAndThePriceFirst(): void
    {
        $raffle = Raffle::factory()->firstStepOnly()->for($this->companyWithAnAccount())->create();

        $this->assertFails(RaffleIncomplete::class, $raffle);
    }

    public function testNeedsTheMinimumProfileOfTheCompany(): void
    {
        $raffle = Raffle::factory()->for(Company::factory())->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);

        $this->assertFails(MinimumProfileIncomplete::class, $raffle);
    }

    public function testNothingIsSavedWhenTheGatewayFails(): void
    {
        $raffle = $this->paidDraft();
        $old = $this->start($raffle);
        $raffle->forceFill(['total_numbers' => 5_000, 'number_price_cents' => 200])->save();
        $this->gatewayIsDown = true;

        $this->assertFails(PaymentGatewayUnavailable::class, $raffle->fresh());

        $this->assertSame(1, ActivationCharge::query()->count());
        $this->assertSame(ActivationChargeStatus::Pending, $old->fresh()->status);
    }

    /**
     * Run the action and say it must fail with the given exception, without asking the gateway for anything.
     *
     * @param class-string<\Throwable> $exception
     */
    private function assertFails(string $exception, Raffle $raffle): void
    {
        $before = ActivationCharge::query()->count();

        try {
            $this->start($raffle);
            $this->fail('The charge should not have been started.');
        } catch (\Throwable $thrown) {
            $this->assertInstanceOf($exception, $thrown);
        }

        $this->assertSame($before, ActivationCharge::query()->count());
    }

    /**
     * Start the charge with the action under test.
     */
    private function start(Raffle $raffle, ?User $payer = null): ActivationCharge
    {
        return app(StartActivationChargeAction::class)->handle($raffle, $payer ?? User::factory()->create());
    }

    /**
     * Create a company that already has a receiving account.
     */
    private function companyWithAnAccount(): Company
    {
        $company = Company::factory()->create();
        ReceivingAccount::factory()->default()->for($company)->create();

        return $company;
    }

    /**
     * Create a draft of the Basic tier, R$ 400 of potential revenue, so the fee is R$ 100.
     *
     * @param array<string, mixed> $attributes
     */
    private function paidDraft(array $attributes = []): Raffle
    {
        return Raffle::factory()->for($this->companyWithAnAccount())->create($attributes + [
            'tier' => RaffleTier::Basic,
            'total_numbers' => 200,
            'number_price_cents' => 200,
        ]);
    }
}
