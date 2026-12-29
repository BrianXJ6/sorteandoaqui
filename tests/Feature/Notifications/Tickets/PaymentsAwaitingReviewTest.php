<?php

namespace Tests\Feature\Notifications\Tickets;

use App\Notifications\Tickets\PaymentsAwaitingReview;
use Illuminate\Contracts\Queue\ShouldQueue;
use Tests\TestCase;

class PaymentsAwaitingReviewTest extends TestCase
{
    public function testCountsTheWaitingPaymentsAndLinksEachRaffle(): void
    {
        $mail = (new PaymentsAwaitingReview([
            ['prize_name' => 'Cesta de café', 'count' => 3, 'url' => 'https://example.com/vendas-a'],
            ['prize_name' => 'Bicicleta', 'count' => 1, 'url' => 'https://example.com/vendas-b'],
        ]))->toMail(new \stdClass());

        $this->assertSame('Você tem 4 pagamentos para conferir', $mail->subject);
        $this->assertContains('[Cesta de café — 3 pagamentos para conferir](https://example.com/vendas-a)', array_map('strval', $mail->introLines));
        $this->assertContains('[Bicicleta — 1 pagamento para conferir](https://example.com/vendas-b)', array_map('strval', $mail->introLines));
    }

    public function testSpeaksInTheSingularForOnePayment(): void
    {
        $mail = (new PaymentsAwaitingReview([['prize_name' => 'Cesta', 'count' => 1, 'url' => 'https://example.com']]))->toMail(new \stdClass());

        $this->assertSame('Você tem 1 pagamento para conferir', $mail->subject);
    }

    public function testGoesByMailInTheQueue(): void
    {
        $notification = new PaymentsAwaitingReview([]);

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
    }
}
