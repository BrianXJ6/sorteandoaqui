<?php

namespace Tests\Feature\Models;

use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
