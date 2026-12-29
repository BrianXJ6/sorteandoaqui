<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\AddRafflePhotoAction;
use App\Exceptions\Raffles\PhotosClosed;
use App\Exceptions\Raffles\TooManyPhotos;
use App\Models\Raffle;
use App\Models\RafflePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AddRafflePhotoActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake();
    }

    public function testKeepsTheFileInTheFolderOfTheRaffleWithANameTheSystemChose(): void
    {
        $raffle = Raffle::factory()->create();

        $photo = $this->add($raffle, UploadedFile::fake()->image('minha foto <script>.jpg'));

        $this->assertSame($raffle->id, $photo->raffle_id);
        $this->assertStringStartsWith('raffles/'.$raffle->id.'/', $photo->path);
        $this->assertStringNotContainsString('script', $photo->path);
        Storage::assertExists($photo->path);
    }

    public function testAcceptsPhotosWhileTheRaffleIsADraftAndWhileItIsOnSale(): void
    {
        $this->assertSame(1, $this->add(Raffle::factory()->create(), UploadedFile::fake()->image('a.jpg'))->raffle->photos()->count());
        $this->assertSame(1, $this->add(Raffle::factory()->active()->create(), UploadedFile::fake()->image('a.jpg'))->raffle->photos()->count());
    }

    public function testAClosedOrCancelledRaffleGetsNoNewPhotos(): void
    {
        foreach ([Raffle::factory()->closed(3)->create(), Raffle::factory()->cancelled()->create()] as $raffle) {
            try {
                $this->add($raffle, UploadedFile::fake()->image('a.jpg'));
                $this->fail('A photo was added to a raffle that is over.');
            } catch (PhotosClosed $exception) {
                $this->assertSame('photo', $exception->field());
            }

            $this->assertSame(0, $raffle->photos()->count());
            $this->assertSame([], Storage::allFiles('raffles/'.$raffle->id));
        }
    }

    public function testAllowsFivePhotosAndRefusesTheSixthWithoutKeepingTheFile(): void
    {
        $raffle = Raffle::factory()->create();

        foreach (range(1, 5) as $n) {
            $this->add($raffle, UploadedFile::fake()->image("{$n}.jpg"));
        }

        try {
            $this->add($raffle, UploadedFile::fake()->image('6.jpg'));
            $this->fail('A sixth photo was accepted.');
        } catch (TooManyPhotos) {
            $this->assertSame(RafflePhoto::MAX_PER_RAFFLE, $raffle->photos()->count());
            $this->assertCount(5, Storage::allFiles('raffles/'.$raffle->id));
        }
    }

    public function testTheLimitIsPerRaffle(): void
    {
        $full = Raffle::factory()->create();
        RafflePhoto::factory()->count(5)->for($full)->create();

        $other = $this->add(Raffle::factory()->create(), UploadedFile::fake()->image('a.jpg'));

        $this->assertNotNull($other->id);
    }

    public function testTheFirstOneSentIsTheCover(): void
    {
        $raffle = Raffle::factory()->create();
        $first = $this->add($raffle, UploadedFile::fake()->image('1.jpg'));
        $this->add($raffle, UploadedFile::fake()->image('2.jpg'));

        $this->assertTrue($raffle->photos()->first()->is($first));
    }

    /**
     * Run the action under test.
     */
    private function add(Raffle $raffle, UploadedFile $file): RafflePhoto
    {
        return app(AddRafflePhotoAction::class)->handle($raffle, $file);
    }
}
