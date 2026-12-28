<?php

namespace Tests\Feature\Jobs\Payments;

use App\Enums\Payments\ActivationChargeStatus;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Jobs\Payments\ConfirmActivationPayment;
use App\Models\ActivationCharge;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConfirmActivationPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function testChecksThePaymentWithTheGatewayAndPublishesTheRaffle(): void
    {
        config(['services.mercadopago.base_url' => 'https://gateway.test', 'services.mercadopago.access_token' => 'TEST-token']);
        $company = Company::factory()->create();
        ReceivingAccount::factory()->default()->for($company)->create();
        $raffle = Raffle::factory()->for($company)->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);
        $charge = ActivationCharge::factory()->for($raffle)->create(['amount_cents' => 10_000]);
        Http::fake(['gateway.test/v1/payments/'.$charge->gateway_payment_id => Http::response([
            'id' => (int) $charge->gateway_payment_id,
            'status' => 'approved',
            'transaction_amount' => 100.0,
            'external_reference' => $charge->reference,
        ])]);

        app()->call([new ConfirmActivationPayment($charge->gateway_payment_id), 'handle']);

        $this->assertSame(ActivationChargeStatus::Paid, $charge->fresh()->status);
        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testIsQueuedAndUniquePerPaymentSoARepeatedNotificationDoesNotQueueItTwice(): void
    {
        $job = new ConfirmActivationPayment('123456');

        $this->assertInstanceOf(ShouldQueue::class, $job);
        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame('123456', $job->uniqueId());
        $this->assertNotSame((new ConfirmActivationPayment('654321'))->uniqueId(), $job->uniqueId());
    }

    public function testTriesAgainWithGrowingWaitsWhenTheGatewayFails(): void
    {
        $job = new ConfirmActivationPayment('123456');

        $this->assertSame(5, $job->tries);
        $this->assertSame([10, 60, 300, 900], $job->backoff());
    }
}
