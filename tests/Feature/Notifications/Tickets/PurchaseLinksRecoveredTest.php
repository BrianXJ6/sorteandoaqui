<?php

namespace Tests\Feature\Notifications\Tickets;

use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Tickets\PurchaseLinksRecovered;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseLinksRecoveredTest extends TestCase
{
    use RefreshDatabase;

    public function testListsOneLinkForEachPurchaseWithTheRaffleAndTheState(): void
    {
        $paid = Purchase::factory()->paid()->for(Raffle::factory()->active()->create(['prize_name' => 'Cesta de café']))->create();
        $reserved = Purchase::factory()->for(Raffle::factory()->active()->create(['prize_name' => 'Bicicleta']))->create();

        $mail = (new PurchaseLinksRecovered(new Collection([$paid, $reserved])))->toMail(new \stdClass());

        $this->assertSame('Os links das suas compras', $mail->subject);
        $this->assertContains('['.'Cesta de café — Paga'.']('.route('purchases.show', $paid->token).')', array_map('strval', $mail->introLines));
        $this->assertContains('['.'Bicicleta — Reservada'.']('.route('purchases.show', $reserved->token).')', array_map('strval', $mail->introLines));
    }

    public function testWarnsThatKnowingAnAddressGivesNoAccess(): void
    {
        $purchase = Purchase::factory()->create();

        $mail = (new PurchaseLinksRecovered(new Collection([$purchase])))->toMail(new \stdClass());

        $this->assertStringContainsString('ninguém tem acesso às suas compras só por saber o seu e-mail', implode(' ', $mail->introLines));
    }

    public function testGoesByMailInTheQueue(): void
    {
        $notification = new PurchaseLinksRecovered(new Collection());

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
    }
}
