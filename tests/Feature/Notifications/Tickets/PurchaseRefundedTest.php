<?php

namespace Tests\Feature\Notifications\Tickets;

use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Tickets\PurchaseRefunded;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseRefundedTest extends TestCase
{
    use RefreshDatabase;

    public function testSaysWhoRecordedTheRefundHowMuchAndForWhichRaffle(): void
    {
        $purchase = $this->purchase();
        $organizer = $purchase->raffle->company->name;

        $mail = (new PurchaseRefunded($purchase))->toMail(new \stdClass());

        $this->assertSame('O estorno da sua compra no sorteio Cesta de café foi registrado', $mail->subject);
        $this->assertSame('Olá, Maria Silva!', $mail->greeting);
        $this->assertContains("O organizador, {$organizer}, registrou o estorno de R\$ 12,50 da sua compra no sorteio Cesta de café.", $mail->introLines);
    }

    public function testTellsTheBuyerToTalkToTheOrganizerIfTheMoneyDidNotArrive(): void
    {
        $mail = (new PurchaseRefunded($this->purchase()))->toMail(new \stdClass());

        $this->assertContains('Se o dinheiro ainda não chegou, fale com o organizador: a devolução é feita por ele, e a plataforma não movimenta o dinheiro.', $mail->introLines);
    }

    public function testGivesTheSecretLinkOfThePurchase(): void
    {
        $purchase = $this->purchase();

        $mail = (new PurchaseRefunded($purchase))->toMail(new \stdClass());

        $this->assertSame(route('purchases.show', $purchase->token), $mail->actionUrl);
    }

    public function testGoesByMailInTheQueueAfterTheCommit(): void
    {
        $notification = new PurchaseRefunded($this->purchase());

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }

    /**
     * Create a refunded purchase of R$ 12,50 in a raffle called Cesta de café.
     */
    private function purchase(): Purchase
    {
        $raffle = Raffle::factory()->active()->create(['prize_name' => 'Cesta de café']);

        return Purchase::factory()->refunded()->for($raffle)->create(['buyer_name' => 'Maria Silva', 'amount_cents' => 1_250]);
    }
}
