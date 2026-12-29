<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\MakeRafflePhotoCoverAction;
use App\Exceptions\Raffles\PhotosClosed;
use App\Models\Raffle;
use App\Models\RafflePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MakeRafflePhotoCoverActionTest extends TestCase
{
    use RefreshDatabase;

    public function testPutsThePhotoFirstAndKeepsTheOrderOfTheOthers(): void
    {
        $raffle = Raffle::factory()->create();
        $a = RafflePhoto::factory()->for($raffle)->create(['position' => 1]);
        $b = RafflePhoto::factory()->for($raffle)->create(['position' => 2]);
        $c = RafflePhoto::factory()->for($raffle)->create(['position' => 3]);
        $d = RafflePhoto::factory()->for($raffle)->create(['position' => 4]);

        app(MakeRafflePhotoCoverAction::class)->handle($c);

        $this->assertSame([$c->id, $a->id, $b->id, $d->id], $raffle->photos()->pluck('id')->all());
        $this->assertSame([1, 2, 3, 4], $raffle->photos()->pluck('position')->all());
    }

    public function testThePhotoThatIsAlreadyTheCoverChangesNothing(): void
    {
        $raffle = Raffle::factory()->create();
        $a = RafflePhoto::factory()->for($raffle)->create(['position' => 1]);
        $b = RafflePhoto::factory()->for($raffle)->create(['position' => 2]);

        app(MakeRafflePhotoCoverAction::class)->handle($a);

        $this->assertSame([$a->id, $b->id], $raffle->photos()->pluck('id')->all());
    }

    public function testOtherRafflesAreNotTouched(): void
    {
        $raffle = Raffle::factory()->create();
        RafflePhoto::factory()->for($raffle)->create(['position' => 1]);
        $photo = RafflePhoto::factory()->for($raffle)->create(['position' => 2]);
        $other = RafflePhoto::factory()->create(['position' => 9]);

        app(MakeRafflePhotoCoverAction::class)->handle($photo);

        $this->assertSame(9, $other->fresh()->position);
    }

    public function testNotAfterTheRaffleIsOver(): void
    {
        $over = Raffle::factory()->cancelled()->create();
        RafflePhoto::factory()->for($over)->create(['position' => 1]);
        $photo = RafflePhoto::factory()->for($over)->create(['position' => 2]);

        $this->expectException(PhotosClosed::class);

        app(MakeRafflePhotoCoverAction::class)->handle($photo);
    }
}
