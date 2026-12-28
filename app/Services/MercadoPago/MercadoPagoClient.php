<?php

namespace App\Services\MercadoPago;

use App\Exceptions\Payments\PaymentGatewayUnavailable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MercadoPagoClient
{
    /**
     * Ask the gateway for a PIX of the platform's own account. The reference goes as the external reference and
     * as the idempotency key, so asking twice with the same reference gives back the same payment instead of a
     * second one. The PIX expires at the given moment, which the gateway accepts from 30 minutes to 30 days
     * away. The notification address is sent only when the application has a public one.
     *
     * @param int $amountCents
     * @param string $description what the payment is for, shown to the payer
     * @param string $payerEmail
     * @param string $reference
     * @param \Carbon\CarbonInterface $expiresAt
     *
     * @return \App\Services\MercadoPago\PixPayment
     *
     * @throws \App\Exceptions\Payments\PaymentGatewayUnavailable
     */
    public function createPixPayment(int $amountCents, string $description, string $payerEmail, string $reference, CarbonInterface $expiresAt): PixPayment
    {
        $body = array_filter([
            'transaction_amount' => round($amountCents / 100, 2),
            'description' => $description,
            'payment_method_id' => 'pix',
            'payer' => ['email' => $payerEmail],
            'external_reference' => $reference,
            'date_of_expiration' => $expiresAt->format('Y-m-d\TH:i:s.vP'),
            'notification_url' => config('services.mercadopago.notification_url'),
        ], fn (mixed $value): bool => $value !== null && $value !== '');

        return PixPayment::fromResponse($this->send(
            fn (PendingRequest $request): Response => $request->withHeaders(['X-Idempotency-Key' => $reference])->post('/v1/payments', $body),
        ));
    }

    /**
     * Ask the gateway for the current state of a payment. The notification is never trusted, so this is how the
     * application learns whether the money really arrived.
     *
     * @param string $paymentId
     *
     * @return \App\Services\MercadoPago\PixPayment
     *
     * @throws \App\Exceptions\Payments\PaymentGatewayUnavailable
     */
    public function findPayment(string $paymentId): PixPayment
    {
        return PixPayment::fromResponse($this->send(
            fn (PendingRequest $request): Response => $request->get('/v1/payments/'.rawurlencode($paymentId)),
        ));
    }

    /**
     * Send a request to the gateway and return the body, turning every failure, such as a missing token, a network
     * error or an answer that is not a success, into one exception, with a log that carries no personal data.
     *
     * @param callable(\Illuminate\Http\Client\PendingRequest): \Illuminate\Http\Client\Response $call
     *
     * @return array<string, mixed>
     *
     * @throws \App\Exceptions\Payments\PaymentGatewayUnavailable
     */
    private function send(callable $call): array
    {
        $token = config('services.mercadopago.access_token');

        if (! is_string($token) || $token === '') {
            Log::error('Mercado Pago is not configured: the access token is missing.');

            throw new PaymentGatewayUnavailable();
        }

        $request = Http::baseUrl((string) config('services.mercadopago.base_url'))
            ->withToken($token)
            ->acceptJson()
            ->asJson()
            ->timeout(15);

        try {
            $response = $call($request);
        } catch (ConnectionException $exception) {
            Log::warning('Mercado Pago did not answer.', ['error' => $exception->getMessage()]);

            throw new PaymentGatewayUnavailable();
        }

        if (! $response->successful()) {
            Log::warning('Mercado Pago refused the request.', [
                'status' => $response->status(),
                'error' => $response->json('message'),
            ]);

            throw new PaymentGatewayUnavailable();
        }

        return $response->json();
    }
}
