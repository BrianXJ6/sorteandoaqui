<?php

namespace App\Services\MercadoPago;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

final class PixPayment
{
    /**
     * Create the payment that the gateway answered with. Only what the application uses is kept, and the
     * amount is turned into cents, since the gateway writes it in reais with decimals.
     *
     * @param string $id the id of the payment in the gateway
     * @param string $status the status that the gateway reports, such as pending, approved or cancelled
     * @param int $amountCents
     * @param string|null $reference the reference that the application sent when it created the payment
     * @param string|null $qrCode the copy-and-paste code of the PIX
     * @param string|null $ticketUrl the page of the gateway with the QR code
     * @param \Carbon\CarbonInterface|null $expiresAt
     *
     * @return void
     */
    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly int $amountCents,
        public readonly ?string $reference,
        public readonly ?string $qrCode,
        public readonly ?string $ticketUrl,
        public readonly ?CarbonInterface $expiresAt,
    ) {
    }

    /**
     * Read the payment from the body that the gateway answers with.
     *
     * @param array<string, mixed> $data
     *
     * @return self
     */
    public static function fromResponse(array $data): self
    {
        $transaction = $data['point_of_interaction']['transaction_data'] ?? [];
        $expiresAt = $data['date_of_expiration'] ?? null;

        return new self(
            id: (string) $data['id'],
            status: (string) $data['status'],
            amountCents: (int) round(((float) $data['transaction_amount']) * 100),
            reference: isset($data['external_reference']) ? (string) $data['external_reference'] : null,
            qrCode: $transaction['qr_code'] ?? null,
            ticketUrl: $transaction['ticket_url'] ?? null,
            expiresAt: is_string($expiresAt) ? Date::parse($expiresAt) : null,
        );
    }

    /**
     * Determine whether the money arrived.
     *
     * @return bool
     */
    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /**
     * Determine whether the payment is closed without the money, which is when it was cancelled, for example
     * because the PIX expired, or refused.
     *
     * @return bool
     */
    public function isClosedWithoutPayment(): bool
    {
        return in_array($this->status, ['cancelled', 'rejected'], true);
    }
}
