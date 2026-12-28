<?php

namespace Tests\Feature\Payments;

use App\Jobs\Payments\ConfirmActivationPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MercadoPagoWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'segredo-da-aplicacao';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.mercadopago.webhook_secret' => self::SECRET]);
        Queue::fake();
    }

    /**
     * The headers that the gateway sends when the payment id is the given one.
     *
     * @return array<string, string>
     */
    private function signed(string $dataId, string $requestId = 'req-1', string $timestamp = '1704908010', string $secret = self::SECRET): array
    {
        $message = 'id:'.strtolower($dataId).';request-id:'.$requestId.';ts:'.$timestamp.';';

        return [
            'x-signature' => 'ts='.$timestamp.',v1='.hash_hmac('sha256', $message, $secret),
            'x-request-id' => $requestId,
        ];
    }

    public function testQueuesTheCheckOfTheOnePaymentThatWasSignedAndAnswersAtOnce(): void
    {
        $response = $this->postJson('/webhooks/mercado-pago?data.id=123456&type=payment', ['action' => 'payment.updated'], $this->signed('123456'));

        $response->assertOk()->assertExactJson(['received' => true]);
        Queue::assertPushed(ConfirmActivationPayment::class, fn (ConfirmActivationPayment $job): bool => $job->gatewayPaymentId === '123456');
        Queue::assertPushed(ConfirmActivationPayment::class, 1);
    }

    public function testReadsThePaymentIdFromTheBodyWhenTheQueryHasNone(): void
    {
        $response = $this->postJson('/webhooks/mercado-pago', ['type' => 'payment', 'data' => ['id' => '777']], $this->signed('777'));

        $response->assertOk();
        Queue::assertPushed(ConfirmActivationPayment::class, fn (ConfirmActivationPayment $job): bool => $job->gatewayPaymentId === '777');
    }

    public function testRefusesANotificationWithoutAValidSignature(): void
    {
        $this->postJson('/webhooks/mercado-pago?data.id=123456&type=payment')->assertUnauthorized();
        $this->postJson('/webhooks/mercado-pago?data.id=123456&type=payment', [], $this->signed('123456', secret: 'outro'))->assertUnauthorized();
        $this->postJson('/webhooks/mercado-pago?data.id=123456&type=payment', [], ['x-signature' => 'ts=1,v1=abc', 'x-request-id' => 'req-1'])->assertUnauthorized();

        Queue::assertNothingPushed();
    }

    public function testASignatureMadeForAnotherPaymentDoesNotAuthorizeThisOne(): void
    {
        $this->postJson('/webhooks/mercado-pago?data.id=999999&type=payment', [], $this->signed('123456'))->assertUnauthorized();

        Queue::assertNothingPushed();
    }

    public function testRefusesEverythingWhenNoSecretIsConfigured(): void
    {
        config(['services.mercadopago.webhook_secret' => null]);

        $this->postJson('/webhooks/mercado-pago?data.id=123456&type=payment', [], $this->signed('123456', secret: ''))->assertUnauthorized();

        Queue::assertNothingPushed();
    }

    public function testAcceptsAndIgnoresTheNotificationsThatAreNotAboutPayments(): void
    {
        $this->postJson('/webhooks/mercado-pago?data.id=123456&type=merchant_order', [], $this->signed('123456'))->assertOk();
        $this->postJson('/webhooks/mercado-pago?data.id=123456', [], $this->signed('123456'))->assertOk();

        Queue::assertNothingPushed();
    }

    public function testNeedsNoCsrfTokenWhileTheRestOfTheSiteStillDoes(): void
    {
        $this->app['env'] = 'local';

        $this->postJson('/webhooks/mercado-pago?data.id=123456&type=payment', [], $this->signed('123456'))->assertOk();
        $this->post('/logout')->assertStatus(419);
    }

    public function testIsLimitedByTheRateLimiter(): void
    {
        $this->assertContains('throttle:120,1', app('router')->getRoutes()->getByName('webhooks.mercado-pago')->gatherMiddleware());
    }
}
