<?php

namespace Tests\Feature\Notifications\Tickets;

use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Tickets\PaymentNotFound;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentNotFoundTest extends TestCase
{
    use RefreshDatabase;

    public function testTellsTheBuyerTheNumbersWereReleasedAndWhatToDo(): void
    {
        $purchase = $this->purchase();

        $mail = (new PaymentNotFound($purchase))->toMail(new \stdClass());

        $this->assertSame('Não encontramos o seu pagamento: sorteio Cesta de café', $mail->subject);
        $this->assertSame('Olá, Maria Silva!', $mail->greeting);
        $this->assertContains('O organizador do sorteio Cesta de café, Padaria do Zé, não encontrou o pagamento da sua compra, e os números voltaram a ficar livres.', $mail->introLines);
        $this->assertStringContainsString('Se você pagou, fale com o organizador', implode(' ', $mail->introLines));
    }

    public function testLinksToThePublicPageOfTheRaffleAndNeverToThePurchase(): void
    {
        $purchase = $this->purchase();

        $mail = (new PaymentNotFound($purchase))->toMail(new \stdClass());

        $this->assertSame('Ver o sorteio', $mail->actionText);
        $this->assertSame(route('raffles.public', $purchase->raffle->slug), $mail->actionUrl);
        $this->assertStringNotContainsString($purchase->token, $mail->actionUrl);
    }

    public function testGoesByMailInTheQueueAfterTheCommit(): void
    {
        $notification = new PaymentNotFound($this->purchase());

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }

    /**
     * Create a purchase of a raffle of a known company.
     */
    private function purchase(): Purchase
    {
        return Purchase::factory()
            ->for(Raffle::factory()->active()->for(Company::factory()->create(['name' => 'Padaria do Zé']))->create(['prize_name' => 'Cesta de café']))
            ->create(['buyer_name' => 'Maria Silva']);
    }
}
