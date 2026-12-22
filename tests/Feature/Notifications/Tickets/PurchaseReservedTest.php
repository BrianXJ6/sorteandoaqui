<?php

namespace Tests\Feature\Notifications\Tickets;

use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Tickets\PurchaseReserved;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PurchaseReservedTest extends TestCase
{
    use RefreshDatabase;

    public function testTellsTheBuyerWhatWasReservedHowMuchItCostsAndUntilWhen(): void
    {
        $purchase = $this->purchase(quantity: 3, amountCents: 750);

        $mail = (new PurchaseReserved($purchase))->toMail(new \stdClass());

        $this->assertSame('Sua reserva no sorteio Cesta de café', $mail->subject);
        $this->assertSame('Olá, Maria Silva!', $mail->greeting);
        $this->assertContains('Você reservou 3 números no sorteio Cesta de café, no valor de R$ 7,50.', $mail->introLines);
        $this->assertContains('Pague por Pix até 15/01/2027 15:30. Depois disso a reserva vence e os números voltam a ficar livres.', $mail->introLines);
    }

    public function testSpeaksInTheSingularForOneNumber(): void
    {
        $mail = (new PurchaseReserved($this->purchase(quantity: 1, amountCents: 500)))->toMail(new \stdClass());

        $this->assertContains('Você reservou 1 número no sorteio Cesta de café, no valor de R$ 5,00.', $mail->introLines);
    }

    public function testGivesTheSecretLinkOfThePurchase(): void
    {
        $purchase = $this->purchase();

        $mail = (new PurchaseReserved($purchase))->toMail(new \stdClass());

        $this->assertSame('Ver minha reserva e pagar', $mail->actionText);
        $this->assertSame(route('purchases.show', $purchase->token), $mail->actionUrl);
    }

    public function testGoesByMailInTheQueueAndOnlyAfterTheReservationIsSaved(): void
    {
        $notification = new PurchaseReserved($this->purchase());

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }

    /**
     * @return array<string, array{PurchaseStatus}>
     */
    public static function statusesWithoutDeadline(): array
    {
        return [
            'the buyer said that they paid' => [PurchaseStatus::UnderReview],
            'the organizer confirmed the payment' => [PurchaseStatus::Paid],
            'the organizer released the reservation' => [PurchaseStatus::Released],
        ];
    }

    #[DataProvider('statusesWithoutDeadline')]
    public function testStillSendsTheLinkWithoutTheDeadlineWhenThePurchaseIsNoLongerReserved(PurchaseStatus $status): void
    {
        $purchase = $this->purchase(quantity: 2, amountCents: 1_000);
        $purchase->forceFill(['status' => $status, 'expires_at' => null])->save();

        $mail = (new PurchaseReserved($purchase->fresh()))->toMail(new \stdClass());

        $this->assertSame('Olá, Maria Silva!', $mail->greeting);
        $this->assertContains('Você reservou 2 números no sorteio Cesta de café, no valor de R$ 10,00.', $mail->introLines);
        $this->assertSame(route('purchases.show', $purchase->token), $mail->actionUrl);
        foreach ($mail->introLines as $line) {
            $this->assertStringNotContainsString('Pague por Pix até', $line);
        }
    }

    /**
     * Create a reservation that expires on a known day.
     */
    private function purchase(int $quantity = 1, int $amountCents = 500): Purchase
    {
        return Purchase::factory()
            ->for(Raffle::factory()->active()->create(['prize_name' => 'Cesta de café']))
            ->create([
                'buyer_name' => 'Maria Silva',
                'quantity' => $quantity,
                'amount_cents' => $amountCents,
                'expires_at' => Carbon::parse('2027-01-15 15:30:00'),
            ]);
    }
}
