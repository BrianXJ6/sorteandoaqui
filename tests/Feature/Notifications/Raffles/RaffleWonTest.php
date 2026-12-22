<?php

namespace Tests\Feature\Notifications\Raffles;

use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Raffles\RaffleWon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RaffleWonTest extends TestCase
{
    use RefreshDatabase;

    public function testTellsTheBuyerThatTheNumberTheyHoldWasDrawnWithTheZerosOfTheRaffle(): void
    {
        $purchase = $this->winnerPurchase(winningNumber: 7, total: 100);

        $mail = (new RaffleWon($purchase))->toMail(new \stdClass());

        $this->assertSame('Você ganhou o sorteio Cesta de café!', $mail->subject);
        $this->assertSame('Parabéns, Maria Silva!', $mail->greeting);
        $this->assertContains('O número 07 foi o sorteado no sorteio Cesta de café, e ele está na sua compra.', $mail->introLines);
    }

    public function testSaysWhoTheOrganizerIsSoTheBuyerCanArrangeThePrize(): void
    {
        $purchase = $this->winnerPurchase(winningNumber: 3, total: 10);
        $organizer = $purchase->raffle->company->name;

        $mail = (new RaffleWon($purchase))->toMail(new \stdClass());

        $this->assertContains("Fale com o organizador, {$organizer}, para combinar a entrega do prêmio.", $mail->introLines);
    }

    public function testGivesTheSecretLinkOfThePurchase(): void
    {
        $purchase = $this->winnerPurchase(winningNumber: 3, total: 10);

        $mail = (new RaffleWon($purchase))->toMail(new \stdClass());

        $this->assertSame('Ver minha compra', $mail->actionText);
        $this->assertSame(route('purchases.show', $purchase->token), $mail->actionUrl);
    }

    public function testGoesByMailInTheQueueAndOnlyAfterTheResultIsSaved(): void
    {
        $notification = new RaffleWon($this->winnerPurchase(winningNumber: 3, total: 10));

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }

    /**
     * Create a closed raffle and return the purchase that holds the number that was drawn.
     */
    private function winnerPurchase(int $winningNumber, int $total): Purchase
    {
        $raffle = Raffle::factory()->closed($winningNumber)->create(['prize_name' => 'Cesta de café', 'total_numbers' => $total]);
        $raffle->winnerPurchase->update(['buyer_name' => 'Maria Silva']);

        return $raffle->winnerPurchase->fresh();
    }
}
