<?php

namespace Tests\Feature\Actions\Payments;

use App\Actions\Payments\ReconcileActivationChargesAction;
use App\Enums\Payments\ActivationChargeStatus;
use App\Models\ActivationCharge;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReconcileActivationChargesActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var array<string, string> the status that the gateway answers with, by payment id
     */
    private array $statuses = [];

    /**
     * @var array<int, string> the payment ids that the gateway is not reachable for
     */
    private array $failing = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.mercadopago.base_url' => 'https://gateway.test', 'services.mercadopago.access_token' => 'TEST-token']);
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        Http::fake(['gateway.test/v1/payments/*' => function (Request $request) {
            $id = basename($request->url());

            if (in_array($id, $this->failing, true)) {
                return Http::response('', 503);
            }

            $charge = ActivationCharge::query()->where('gateway_payment_id', $id)->firstOrFail();

            return Http::response([
                'id' => (int) $id,
                'status' => $this->statuses[$id] ?? 'pending',
                'transaction_amount' => $charge->amount_cents / 100,
                'external_reference' => $charge->reference,
            ]);
        }]);
    }

    public function testFindsThePaymentsThatWereMadeWithoutANotification(): void
    {
        $paid = $this->charge();
        $waiting = $this->charge();
        $this->statuses[$paid->gateway_payment_id] = 'approved';

        $found = $this->reconcile();

        $this->assertSame(1, $found);
        $this->assertSame(ActivationChargeStatus::Paid, $paid->fresh()->status);
        $this->assertSame(ActivationChargeStatus::Pending, $waiting->fresh()->status);
    }

    public function testAlsoChecksTheChargesCancelledByAChangeOfTheAmountWhileTheirPixIsValid(): void
    {
        $cancelled = $this->charge(['status' => ActivationChargeStatus::Cancelled]);
        $this->statuses[$cancelled->gateway_payment_id] = 'approved';

        $this->assertSame(1, $this->reconcile());
        $this->assertSame(ActivationChargeStatus::Paid, $cancelled->fresh()->status);
    }

    public function testClosesThePendingChargesThatWentPastTheirTime(): void
    {
        $old = $this->charge(['expires_at' => Carbon::now()->subMinute()]);

        $this->reconcile();

        $this->assertSame(ActivationChargeStatus::Expired, $old->fresh()->status);
    }

    public function testLeavesAloneTheChargesThatCannotBePaidAnyMore(): void
    {
        $paid = ActivationCharge::factory()->paid()->create();
        $expired = ActivationCharge::factory()->expired()->create();
        $tooOld = $this->charge(['created_at' => Carbon::now()->subHours(26)]);
        $withoutPayment = $this->charge(['gateway_payment_id' => null]);

        $this->assertSame(0, $this->reconcile());

        Http::assertNothingSent();
        $this->assertSame(ActivationChargeStatus::Paid, $paid->fresh()->status);
        $this->assertSame(ActivationChargeStatus::Expired, $expired->fresh()->status);
        $this->assertSame(ActivationChargeStatus::Pending, $tooOld->fresh()->status);
        $this->assertSame(ActivationChargeStatus::Pending, $withoutPayment->fresh()->status);
    }

    public function testChecksAChargeThatIsExactlyAtTheEdgeOfTheWindow(): void
    {
        $edge = $this->charge(['created_at' => Carbon::now()->subHours(25)]);
        $outside = $this->charge(['created_at' => Carbon::now()->subHours(25)->subSecond()]);

        $this->reconcile();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/'.$edge->gateway_payment_id));
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/'.$outside->gateway_payment_id));
    }

    public function testAGatewayThatFailsForOneChargeDoesNotStopTheOthers(): void
    {
        $failing = $this->charge();
        $paid = $this->charge();
        $this->failing[] = $failing->gateway_payment_id;
        $this->statuses[$paid->gateway_payment_id] = 'approved';

        $found = $this->reconcile();

        $this->assertSame(1, $found);
        $this->assertSame(ActivationChargeStatus::Pending, $failing->fresh()->status);
        $this->assertSame(ActivationChargeStatus::Paid, $paid->fresh()->status);
    }

    /**
     * Run the action under test.
     */
    private function reconcile(): int
    {
        return app(ReconcileActivationChargesAction::class)->handle();
    }

    /**
     * Create a pending charge of a Basic draft that has a receiving account.
     *
     * @param array<string, mixed> $attributes
     */
    private function charge(array $attributes = []): ActivationCharge
    {
        $company = Company::factory()->create();
        ReceivingAccount::factory()->default()->for($company)->create();
        $raffle = Raffle::factory()->for($company)->create(['tier' => 'basic', 'total_numbers' => 200, 'number_price_cents' => 200]);

        return ActivationCharge::factory()->for($raffle)->create($attributes + ['amount_cents' => 10_000, 'created_at' => Carbon::now()]);
    }
}
