<?php

namespace Tests\Feature\Models;

use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    public function testCastsTheStoredAttributes(): void
    {
        $purchase = Purchase::factory()->create()->fresh();

        $this->assertSame(PurchaseStatus::Reserved, $purchase->status);
        $this->assertNotNull($purchase->expires_at);
        $this->assertSame(1, $purchase->quantity);
    }

    public function testHasNoExpiryOnceItIsUnderReviewOrPaid(): void
    {
        $this->assertNull(Purchase::factory()->underReview()->create()->expires_at);
        $this->assertNull(Purchase::factory()->paid()->create()->expires_at);
    }

    public function testListsTheStatusesThatStillHoldNumbersWithoutHavingBeenPaid(): void
    {
        $this->assertSame([PurchaseStatus::Reserved, PurchaseStatus::UnderReview], PurchaseStatus::unpaid());
    }

    public function testRejectsTwoPurchasesWithTheSameToken(): void
    {
        $purchase = Purchase::factory()->create();

        $this->expectException(QueryException::class);

        Purchase::factory()->create(['token' => $purchase->token]);
    }

    public function testKeepsTheAmountsThatDoNotFitInAnInteger(): void
    {
        $purchase = Purchase::factory()->create(['amount_cents' => 100_000_000_000]);

        $this->assertSame(100_000_000_000, $purchase->fresh()->amount_cents);
    }

    public function testBelongsToItsRaffleAndHoldsItsTickets(): void
    {
        $raffle = Raffle::factory()->active()->create();
        $purchase = Purchase::factory()->for($raffle)->create();
        $ticket = Ticket::factory()->for($purchase)->create(['number' => 7]);

        $this->assertTrue($purchase->raffle->is($raffle));
        $this->assertTrue($raffle->purchases->first()->is($purchase));
        $this->assertTrue($purchase->tickets->first()->is($ticket));
    }

    public function testDeletesThePurchasesWhenTheRaffleIsDeleted(): void
    {
        $purchase = Purchase::factory()->create();

        Raffle::findOrFail($purchase->raffle_id)->delete();

        $this->assertDatabaseMissing('purchases', ['id' => $purchase->id]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function buyerNames(): array
    {
        return [
            'two names' => ['Maria Silva', 'Maria S.'],
            'many names keep the first and the initial of the last' => ['Maria da Silva Souza', 'Maria S.'],
            'a single name stays whole' => ['Maria', 'Maria'],
            'extra spaces around and between' => ['  Maria    Silva  ', 'Maria S.'],
            'initial in lower case comes up in upper case' => ['maria silva', 'maria S.'],
            'accented initial' => ['Ana Ávila', 'Ana Á.'],
            'tab and line break count as spaces' => ["Maria\tda\nSilva", 'Maria S.'],
        ];
    }

    #[DataProvider('buyerNames')]
    public function testShowsTheBuyerToThePublicByTheFirstNameAndTheInitialOfTheLast(string $name, string $expected): void
    {
        $purchase = Purchase::factory()->make(['buyer_name' => $name]);

        $this->assertSame($expected, $purchase->publicBuyerName());
    }
}
