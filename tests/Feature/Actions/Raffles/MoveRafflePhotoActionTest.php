<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\MoveRafflePhotoAction;
use App\Exceptions\Raffles\PhotosClosed;
use App\Models\Raffle;
use App\Models\RafflePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class MoveRafflePhotoActionTest extends TestCase
{
    use RefreshDatabase;

    public function testMovesAPhotoOnePlaceUpAndOneDown(): void
    {
        [$raffle, $a, $b, $c] = $this->withThreePhotos();

        $this->move($c, 'up');
        $this->assertSame([$a->id, $c->id, $b->id], $raffle->photos()->pluck('id')->all());

        $this->move($a, 'down');
        $this->assertSame([$c->id, $a->id, $b->id], $raffle->photos()->pluck('id')->all());
    }

    public function testTheCoverCannotGoFurtherUpAndTheLastCannotGoFurtherDown(): void
    {
        [$raffle, $a, $b, $c] = $this->withThreePhotos();

        $this->move($a, 'up');
        $this->move($c, 'down');

        $this->assertSame([$a->id, $b->id, $c->id], $raffle->photos()->pluck('id')->all());
    }

    public function testTheCoverIsTheFirstAfterMovingASecondOneUp(): void
    {
        [$raffle, $a, $b] = $this->withThreePhotos();

        $this->move($b, 'up');

        $this->assertTrue($raffle->photos()->first()->is($b));
    }

    public function testRewritesThePlacesFromOneEvenWhenTheOldOnesRepeated(): void
    {
        $raffle = Raffle::factory()->create();
        $a = RafflePhoto::factory()->for($raffle)->create(['position' => 0]);
        $b = RafflePhoto::factory()->for($raffle)->create(['position' => 0]);

        $this->move($b, 'up');

        $this->assertSame([[$b->id, 1], [$a->id, 2]], $raffle->photos()->get()->map(fn (RafflePhoto $p): array => [$p->id, $p->position])->all());
    }

    public function testOnlyThePhotosOfThatRaffleMove(): void
    {
        [, $a, $b] = $this->withThreePhotos();
        $other = RafflePhoto::factory()->create(['position' => 7]);

        $this->move($b, 'up');

        $this->assertSame(7, $other->fresh()->position);
    }

    public function testWorksOnSaleButNotAfterTheRaffleIsOver(): void
    {
        $onSale = Raffle::factory()->active()->create();
        $first = RafflePhoto::factory()->for($onSale)->create(['position' => 1]);
        $second = RafflePhoto::factory()->for($onSale)->create(['position' => 2]);
        $this->move($second, 'up');
        $this->assertTrue($onSale->photos()->first()->is($second));

        foreach ([Raffle::factory()->closed(3)->create(), Raffle::factory()->cancelled()->create()] as $over) {
            $photo = RafflePhoto::factory()->for($over)->create(['position' => 1]);

            try {
                $this->move($photo, 'down');
                $this->fail('A photo moved after the raffle was over.');
            } catch (PhotosClosed) {
                $this->assertSame(1, $photo->fresh()->position);
            }
        }
        $this->assertNotNull($first->id);
    }

    public function testTheDirectionIsUpOrDown(): void
    {
        $photo = RafflePhoto::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->move($photo, 'sideways');
    }

    /**
     * Run the action under test.
     */
    private function move(RafflePhoto $photo, string $direction): void
    {
        app(MoveRafflePhotoAction::class)->handle($photo, $direction);
    }

    /**
     * Create a raffle on sale with three photos, in places one to three.
     *
     * @return array{Raffle, RafflePhoto, RafflePhoto, RafflePhoto}
     */
    private function withThreePhotos(): array
    {
        $raffle = Raffle::factory()->active()->create();

        return [
            $raffle,
            RafflePhoto::factory()->for($raffle)->create(['position' => 1]),
            RafflePhoto::factory()->for($raffle)->create(['position' => 2]),
            RafflePhoto::factory()->for($raffle)->create(['position' => 3]),
        ];
    }
}
