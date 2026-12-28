<?php

namespace App\Services\MercadoPago;

class WebhookSignature
{
    /**
     * Determine whether a notification really came from the gateway. The header carries a timestamp and a
     * HMAC-SHA256 in hexadecimal, made with the secret of the application over a text that joins the id of the
     * payment, the id of the request and the timestamp; a part that the request did not bring is left out of the
     * text. Without a configured secret nothing is valid, so a missing configuration never opens the door.
     *
     * @param string|null $signatureHeader the value of the x-signature header, such as ts=1704908010,v1=abc
     * @param string|null $requestId the value of the x-request-id header
     * @param string|null $dataId the id of the payment that came in the query string
     *
     * @return bool
     */
    public function isValid(?string $signatureHeader, ?string $requestId, ?string $dataId): bool
    {
        $secret = config('services.mercadopago.webhook_secret');

        if (! is_string($secret) || $secret === '' || $signatureHeader === null) {
            return false;
        }

        $parts = [];

        foreach (explode(',', $signatureHeader) as $piece) {
            [$key, $value] = array_pad(explode('=', trim($piece), 2), 2, null);
            $parts[$key] = $value;
        }

        $timestamp = $parts['ts'] ?? null;
        $hash = $parts['v1'] ?? null;

        if ($timestamp === null || $timestamp === '' || $hash === null || $hash === '') {
            return false;
        }

        $message = '';

        if ($dataId !== null && $dataId !== '') {
            $message .= 'id:'.strtolower($dataId).';';
        }

        if ($requestId !== null && $requestId !== '') {
            $message .= 'request-id:'.$requestId.';';
        }

        $message .= 'ts:'.$timestamp.';';

        return hash_equals(hash_hmac('sha256', $message, $secret), $hash);
    }
}
