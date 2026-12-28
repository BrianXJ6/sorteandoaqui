<?php

namespace App\Http\Resources\Payments;

use App\Models\ActivationCharge;
use App\Models\Raffle;
use App\Services\Qr\QrCodeSvgGenerator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the organizer sees of the PIX of the activation fee: how much, until when, the QR code and the copy-and-paste code, and
 * whether it can still be paid. The code of the gateway never leaves.
 *
 * @property ActivationCharge $resource
 */
class ActivationChargeResource extends JsonResource
{
    /**
     * Transform the charge into what the payment screen needs.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $charge = $this->resource;

        return [
            'status' => $charge->status->value,
            'amount' => Raffle::formatReais($charge->amount_cents),
            'expires_at' => $charge->expires_at->toIso8601String(),
            'is_payable' => $charge->isPayable(),
            'qr_code' => $charge->qr_code,
            'qr_svg' => $charge->qr_code === null ? null : app(QrCodeSvgGenerator::class)->generate($charge->qr_code),
            'ticket_url' => $charge->ticket_url,
        ];
    }
}
