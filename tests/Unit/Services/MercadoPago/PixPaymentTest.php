<?php

namespace Tests\Unit\Services\MercadoPago;

use App\Services\MercadoPago\PixPayment;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PixPaymentTest extends TestCase
{
    /**
     * @return array<string, array{float|int|string, int}>
     */
    public static function amounts(): array
    {
        return [
            'a round amount' => [100.0, 10_000],
            'cents that a float cannot hold exactly' => [100.1, 10_010],
            'five cents' => [0.05, 5],
            'an amount that came as text' => ['997.00', 99_700],
        ];
    }

    #[DataProvider('amounts')]
    public function testTurnsTheAmountInReaisIntoCents(float|int|string $reais, int $expectedCents): void
    {
        $payment = PixPayment::fromResponse(['id' => 1, 'status' => 'pending', 'transaction_amount' => $reais]);

        $this->assertSame($expectedCents, $payment->amountCents);
    }

    public function testReadsEverythingTheApplicationUses(): void
    {
        $payment = PixPayment::fromResponse([
            'id' => 1234567890,
            'status' => 'pending',
            'transaction_amount' => 10,
            'external_reference' => 'ref-1',
            'date_of_expiration' => '2027-01-10T12:30:00.000-03:00',
            'point_of_interaction' => ['transaction_data' => ['qr_code' => 'code', 'ticket_url' => 'https://example.com/t']],
        ]);

        $this->assertSame('1234567890', $payment->id);
        $this->assertSame('ref-1', $payment->reference);
        $this->assertSame('code', $payment->qrCode);
        $this->assertSame('https://example.com/t', $payment->ticketUrl);
        $this->assertSame('2027-01-10 15:30:00', $payment->expiresAt->utc()->toDateTimeString());
    }

    public function testAnswersWithoutTheQrCodeOrTheExpirationAreAccepted(): void
    {
        $payment = PixPayment::fromResponse(['id' => 1, 'status' => 'approved', 'transaction_amount' => 1]);

        $this->assertNull($payment->qrCode);
        $this->assertNull($payment->ticketUrl);
        $this->assertNull($payment->expiresAt);
        $this->assertNull($payment->reference);
    }

    public function testOnlyApprovedMeansThatTheMoneyArrived(): void
    {
        $this->assertTrue($this->withStatus('approved')->isApproved());

        foreach (['pending', 'in_process', 'authorized', 'cancelled', 'rejected', 'refunded'] as $status) {
            $this->assertFalse($this->withStatus($status)->isApproved(), $status);
        }
    }

    public function testCancelledAndRejectedCloseThePaymentWithoutTheMoney(): void
    {
        foreach (['cancelled', 'rejected'] as $status) {
            $this->assertTrue($this->withStatus($status)->isClosedWithoutPayment(), $status);
        }

        foreach (['pending', 'in_process', 'approved'] as $status) {
            $this->assertFalse($this->withStatus($status)->isClosedWithoutPayment(), $status);
        }
    }

    /**
     * Create a payment with the given status.
     */
    private function withStatus(string $status): PixPayment
    {
        return PixPayment::fromResponse(['id' => 1, 'status' => $status, 'transaction_amount' => 1]);
    }
}
