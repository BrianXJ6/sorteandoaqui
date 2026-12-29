<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\DeleteRafflePhotoAction;
use App\Models\RafflePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeleteRafflePhotoActionTest extends TestCase
{
    use RefreshDatabase;

    public function testRemovesTheRowAndTheFile(): void
    {
        Storage::fake();
        Storage::put('raffles/1/a.jpg', 'x');
        $photo = RafflePhoto::factory()->create(['path' => 'raffles/1/a.jpg']);

        app(DeleteRafflePhotoAction::class)->handle($photo);

        $this->assertDatabaseMissing('raffle_photos', ['id' => $photo->id]);
        Storage::assertMissing('raffles/1/a.jpg');
    }

    public function testAFileThatIsAlreadyGoneDoesNotKeepTheRow(): void
    {
        Storage::fake();
        $photo = RafflePhoto::factory()->create(['path' => 'raffles/1/lost.jpg']);

        app(DeleteRafflePhotoAction::class)->handle($photo);

        $this->assertDatabaseMissing('raffle_photos', ['id' => $photo->id]);
    }

    public function testOnlyThatPhotoGoes(): void
    {
        Storage::fake();
        Storage::put('raffles/1/a.jpg', 'x');
        Storage::put('raffles/1/b.jpg', 'x');
        $gone = RafflePhoto::factory()->create(['path' => 'raffles/1/a.jpg']);
        $kept = RafflePhoto::factory()->create(['path' => 'raffles/1/b.jpg']);

        app(DeleteRafflePhotoAction::class)->handle($gone);

        $this->assertDatabaseHas('raffle_photos', ['id' => $kept->id]);
        Storage::assertExists('raffles/1/b.jpg');
    }
}
