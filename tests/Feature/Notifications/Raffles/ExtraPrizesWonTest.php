<?php

namespace Tests\Feature\Notifications\Raffles;

use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Raffles\ExtraPrizesWon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExtraPrizesWonTest extends TestCase
{
    use RefreshDatabase;

    public function testTellsTheOnePrizeInTheSingular(): void
    {
        $purchase = $this->purchase();

        $mail = (new ExtraPrizesWon($purchase, ['Vale-compras']))->toMail(new \stdClass());

        $this->assertSame('Você ganhou um prêmio extra no sorteio Cesta de café!', $mail->subject);
        $this->assertSame('Parabéns, Maria Silva!', $mail->greeting);
        $this->assertContains('O sorteio Cesta de café foi encerrado e você ganhou este prêmio extra:', $mail->introLines);
        $this->assertContains('- Vale-compras', $mail->introLines);
    }

    public function testListsEveryPrizeInThePlural(): void
    {
        $mail = (new ExtraPrizesWon($this->purchase(), ['Vale-compras', 'Churrasqueira']))->toMail(new \stdClass());

        $this->assertSame('Você ganhou prêmios extras no sorteio Cesta de café!', $mail->subject);
        $this->assertContains('O sorteio Cesta de café foi encerrado e você ganhou estes prêmios extras:', $mail->introLines);
        $this->assertContains('- Vale-compras', $mail->introLines);
        $this->assertContains('- Churrasqueira', $mail->introLines);
    }

    public function testSaysWhoToTalkToAndGivesTheSecretLinkOfThePurchase(): void
    {
        $purchase = $this->purchase();
        $organizer = $purchase->raffle->company->name;

        $mail = (new ExtraPrizesWon($purchase, ['X']))->toMail(new \stdClass());

        $this->assertContains("Fale com o organizador, {$organizer}, para combinar a entrega.", $mail->introLines);
        $this->assertSame(route('purchases.show', $purchase->token), $mail->actionUrl);
    }

    public function testGoesByMailInTheQueueAfterTheCommit(): void
    {
        $notification = new ExtraPrizesWon($this->purchase(), ['X']);

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }

    /**
     * Create the purchase of the winner, in a raffle called Cesta de café.
     */
    private function purchase(): Purchase
    {
        $raffle = Raffle::factory()->closed()->create(['prize_name' => 'Cesta de café']);

        return Purchase::factory()->paid()->for($raffle)->create(['buyer_name' => 'Maria Silva']);
    }
}
