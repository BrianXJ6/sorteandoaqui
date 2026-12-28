<?php

namespace Tests\Feature\Services\MercadoPago;

use App\Exceptions\Payments\PaymentGatewayUnavailable;
use App\Services\MercadoPago\MercadoPagoClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class MercadoPagoClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.mercadopago.base_url' => 'https://gateway.test',
            'services.mercadopago.access_token' => 'TEST-token',
            'services.mercadopago.notification_url' => null,
        ]);
    }

    /**
     * The body that the gateway answers with when a PIX is created.
     *
     * @return array<string, mixed>
     */
    private function pixBody(string $status = 'pending'): array
    {
        return [
            'id' => 1234567890,
            'status' => $status,
            'transaction_amount' => 100.0,
            'external_reference' => 'ref-1',
            'date_of_expiration' => '2027-01-10T12:30:00.000-03:00',
            'point_of_interaction' => ['transaction_data' => [
                'qr_code' => '00020126copiaecola',
                'qr_code_base64' => 'AAAA',
                'ticket_url' => 'https://www.mercadopago.com.br/payments/1234567890/ticket',
            ]],
        ];
    }

    public function testCreatesThePixWithTheAmountInReaisTheReferenceAndTheExpiration(): void
    {
        Http::fake(['gateway.test/v1/payments' => Http::response($this->pixBody(), 201)]);

        $payment = (new MercadoPagoClient())->createPixPayment(
            10_000,
            'Taxa de ativação',
            'organizer@example.com',
            'ref-1',
            Carbon::parse('2027-01-10 12:30:00', 'America/Recife'),
        );

        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://gateway.test/v1/payments'
                && $request->hasHeader('Authorization', 'Bearer TEST-token')
                && $request->hasHeader('X-Idempotency-Key', 'ref-1')
                && $request['transaction_amount'] === 100.0
                && $request['payment_method_id'] === 'pix'
                && $request['payer'] === ['email' => 'organizer@example.com']
                && $request['external_reference'] === 'ref-1'
                && $request['date_of_expiration'] === '2027-01-10T12:30:00.000-03:00'
                && ! isset($request['notification_url']);
        });
        $this->assertSame('1234567890', $payment->id);
        $this->assertSame('00020126copiaecola', $payment->qrCode);
    }

    public function testSendsTheNotificationAddressOnlyWhenTheApplicationHasAPublicOne(): void
    {
        config(['services.mercadopago.notification_url' => 'https://app.example.com/webhooks/mercado-pago']);
        Http::fake(['gateway.test/*' => Http::response($this->pixBody(), 201)]);

        (new MercadoPagoClient())->createPixPayment(10_000, 'Taxa', 'organizer@example.com', 'ref-1', Carbon::now()->addDay());

        Http::assertSent(fn (Request $request): bool => $request['notification_url'] === 'https://app.example.com/webhooks/mercado-pago');
    }

    public function testKeepsTheCentsOfAnAmountThatIsNotRound(): void
    {
        Http::fake(['gateway.test/*' => Http::response($this->pixBody(), 201)]);

        (new MercadoPagoClient())->createPixPayment(99_700, 'Taxa', 'organizer@example.com', 'ref-1', Carbon::now()->addDay());

        Http::assertSent(fn (Request $request): bool => $request['transaction_amount'] === 997.0);
    }

    public function testFindsAPaymentByItsId(): void
    {
        Http::fake(['gateway.test/v1/payments/1234567890' => Http::response($this->pixBody('approved'))]);

        $payment = (new MercadoPagoClient())->findPayment('1234567890');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer TEST-token'));
        $this->assertTrue($payment->isApproved());
        $this->assertSame(10_000, $payment->amountCents);
    }

    public function testWithoutAnAccessTokenItNeverCallsTheGateway(): void
    {
        config(['services.mercadopago.access_token' => '']);
        Http::fake();
        Log::spy();

        try {
            (new MercadoPagoClient())->findPayment('1234567890');
            $this->fail('The missing token should stop the call.');
        } catch (PaymentGatewayUnavailable) {
            Http::assertNothingSent();
        }
    }

    public function testAnAnswerThatIsNotASuccessBecomesOneExceptionWithoutPersonalDataInTheLog(): void
    {
        Http::fake(['gateway.test/*' => Http::response(['message' => 'invalid payer', 'cause' => [['payer' => 'organizer@example.com']]], 400)]);
        Log::spy();

        try {
            (new MercadoPagoClient())->createPixPayment(10_000, 'Taxa', 'organizer@example.com', 'ref-1', Carbon::now()->addDay());
            $this->fail('A refused request should throw.');
        } catch (PaymentGatewayUnavailable $exception) {
            $this->assertSame('payment', $exception->field());
        }

        Log::shouldHaveReceived('warning')->once()->with('Mercado Pago refused the request.', ['status' => 400, 'error' => 'invalid payer']);
    }

    public function testAServerErrorBecomesTheSameException(): void
    {
        Http::fake(['gateway.test/*' => Http::response('', 503)]);

        $this->expectException(PaymentGatewayUnavailable::class);

        (new MercadoPagoClient())->findPayment('1234567890');
    }

    public function testAGatewayThatDoesNotAnswerBecomesTheSameException(): void
    {
        Http::fake(['gateway.test/*' => fn () => throw new ConnectionException('timeout')]);

        $this->expectException(PaymentGatewayUnavailable::class);

        (new MercadoPagoClient())->findPayment('1234567890');
    }
}
