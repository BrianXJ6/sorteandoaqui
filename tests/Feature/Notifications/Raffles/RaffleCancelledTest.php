<?php

namespace Tests\Feature\Notifications\Raffles;

use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Raffles\RaffleCancelled;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RaffleCancelledTest extends TestCase
{
    use RefreshDatabase;

    public function testTellsTheBuyerWhichRaffleWasCancelledAndByWhom(): void
    {
        $mail = (new RaffleCancelled($this->purchase()))->toMail(new \stdClass());

        $this->assertSame('O sorteio Cesta de café foi cancelado', $mail->subject);
        $this->assertSame('Olá, Maria Silva!', $mail->greeting);
        $this->assertContains('O organizador, Padaria do Zé, cancelou o sorteio Cesta de café.', $mail->introLines);
    }

    public function testSaysThatTheMoneyComesBackFromTheOrganizerAndNotFromThePlatform(): void
    {
        $mail = (new RaffleCancelled($this->purchase()))->toMail(new \stdClass());

        $this->assertContains(
            'Se você já pagou, fale com Padaria do Zé para combinar a devolução do valor: o pagamento foi feito direto a quem organizou o sorteio, então é com essa pessoa que o dinheiro volta.',
            $mail->introLines,
        );
    }

    public function testGivesTheSecretLinkOfThePurchase(): void
    {
        $purchase = $this->purchase();

        $mail = (new RaffleCancelled($purchase))->toMail(new \stdClass());

        $this->assertSame('Ver minha compra', $mail->actionText);
        $this->assertSame(route('purchases.show', $purchase->token), $mail->actionUrl);
    }

    public function testGoesByMailInTheQueueAndOnlyAfterTheCancellationIsSaved(): void
    {
        $notification = new RaffleCancelled($this->purchase());

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }

    /**
     * Create the purchase of a buyer in a raffle that was cancelled.
     */
    private function purchase(): Purchase
    {
        $raffle = Raffle::factory()->cancelled()->for(Company::factory()->state(['name' => 'Padaria do Zé']))->create(['prize_name' => 'Cesta de café']);

        return Purchase::factory()->paid()->for($raffle)->create(['buyer_name' => 'Maria Silva']);
    }
}
