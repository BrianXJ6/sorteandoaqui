<?php

namespace Tests\Feature\Notifications\Tickets;

use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use App\Notifications\Tickets\PaymentConfirmed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentConfirmedTest extends TestCase
{
    use RefreshDatabase;

    public function testConfirmsThePaymentWithTheNumbersWrittenWithTheZerosOfTheRaffle(): void
    {
        $purchase = $this->purchase(total: 100, numbers: [42, 7]);

        $mail = (new PaymentConfirmed($purchase))->toMail(new \stdClass());

        $this->assertSame('Pagamento confirmado: sorteio Cesta de café', $mail->subject);
        $this->assertSame('Olá, Maria Silva!', $mail->greeting);
        $this->assertContains('O organizador confirmou o seu pagamento no sorteio Cesta de café.', $mail->introLines);
        $this->assertContains('Seus números: 07, 42.', $mail->introLines);
    }

    public function testSpeaksInTheSingularForOneNumber(): void
    {
        $mail = (new PaymentConfirmed($this->purchase(total: 100, numbers: [5])))->toMail(new \stdClass());

        $this->assertContains('Seu número: 05.', $mail->introLines);
    }

    public function testGivesTheSecretLinkToSeeTheTicketsAgain(): void
    {
        $purchase = $this->purchase(total: 10, numbers: [1]);

        $mail = (new PaymentConfirmed($purchase))->toMail(new \stdClass());

        $this->assertSame('Ver meus bilhetes', $mail->actionText);
        $this->assertSame(route('purchases.show', $purchase->token), $mail->actionUrl);
    }

    public function testGoesByMailInTheQueueAndOnlyAfterThePaymentIsSaved(): void
    {
        $notification = new PaymentConfirmed($this->purchase(total: 10, numbers: [1]));

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }

    /**
     * Create a paid purchase that holds the given numbers.
     *
     * @param array<int, int> $numbers
     */
    private function purchase(int $total, array $numbers): Purchase
    {
        $purchase = Purchase::factory()
            ->paid()
            ->for(Raffle::factory()->active()->create(['prize_name' => 'Cesta de café', 'total_numbers' => $total]))
            ->create(['buyer_name' => 'Maria Silva', 'quantity' => count($numbers)]);

        foreach ($numbers as $number) {
            Ticket::factory()->for($purchase)->create(['number' => $number]);
        }

        return $purchase;
    }
}
