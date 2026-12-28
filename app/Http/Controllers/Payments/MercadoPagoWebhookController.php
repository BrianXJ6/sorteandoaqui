<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Jobs\Payments\ConfirmActivationPayment;
use App\Services\MercadoPago\WebhookSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MercadoPagoWebhookController extends Controller
{
    /**
     * Receive a notification of the gateway. The signature is checked first and anything that does not pass is refused,
     * and then the answer is sent at once, since the gateway waits only a few seconds, while the real work, which asks
     * the gateway about the payment, goes to the queue. Only the notifications about payments matter, and the others are
     * accepted and ignored so the gateway does not send them again. PHP turns the dot of the `data.id` query parameter
     * into an underscore, so both spellings are read, and the body is the last place to look.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Services\MercadoPago\WebhookSignature $signature
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function __invoke(Request $request, WebhookSignature $signature): JsonResponse
    {
        $dataId = $request->query('data_id') ?? $request->query('data.id') ?? $request->input('data.id');
        $dataId = is_scalar($dataId) ? (string) $dataId : null;

        if (! $signature->isValid($request->header('x-signature'), $request->header('x-request-id'), $dataId)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $type = $request->query('type') ?? $request->input('type');

        if ($type === 'payment' && $dataId !== null && $dataId !== '') {
            dispatch(new ConfirmActivationPayment($dataId));
        }

        return response()->json(['received' => true]);
    }
}
