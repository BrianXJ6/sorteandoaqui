<?php

namespace Tests\Feature\Models;

use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    public function testBelongsToTheRaffleOfItsPurchase(): void
    {
        $purchase = Purchase::factory()->create();

        $ticket = Ticket::factory()->for($purchase)->create();

        $this->assertSame($purchase->raffle_id, $ticket->raffle_id);
        $this->assertTrue($ticket->raffle->is($purchase->raffle));
        $this->assertTrue($ticket->purchase->is($purchase));
        $this->assertTrue($purchase->raffle->tickets->first()->is($ticket));
    }

    public function testRejectsTheSameNumberTwiceInTheSameRaffle(): void
    {
        $raffle = Raffle::factory()->active()->create();
        $first = Purchase::factory()->for($raffle)->create();
        $second = Purchase::factory()->for($raffle)->create();
        Ticket::factory()->for($first)->create(['number' => 7]);

        $this->expectException(QueryException::class);

        Ticket::factory()->for($second)->create(['number' => 7]);
    }

    public function testAllowsTheSameNumberInDifferentRaffles(): void
    {
        $first = Ticket::factory()->create(['number' => 7]);
        $second = Ticket::factory()->create(['number' => 7]);

        $this->assertNotSame($first->raffle_id, $second->raffle_id);
    }

    public function testFreesTheNumbersWhenThePurchaseIsDeleted(): void
    {
        $ticket = Ticket::factory()->create(['number' => 7]);

        Purchase::findOrFail($ticket->purchase_id)->delete();

        $this->assertDatabaseMissing('tickets', ['id' => $ticket->id]);
    }

    public function testDeletesTheNumbersWhenTheRaffleIsDeleted(): void
    {
        $ticket = Ticket::factory()->create();

        Raffle::findOrFail($ticket->raffle_id)->delete();

        $this->assertDatabaseMissing('tickets', ['id' => $ticket->id]);
    }
}
