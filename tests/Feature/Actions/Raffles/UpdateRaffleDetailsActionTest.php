<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\UpdateRaffleDetailsAction;
use App\DTOs\Raffles\RaffleDetailsDto;
use App\Exceptions\Raffles\RaffleFieldsLocked;
use App\Models\Raffle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateRaffleDetailsActionTest extends TestCase
{
    use RefreshDatabase;

    public function testChangesThePrizeAndTheDescriptionOfADraft(): void
    {
        $raffle = Raffle::factory()->create(['prize_name' => 'Cesta', 'description' => 'Antiga']);

        $result = app(UpdateRaffleDetailsAction::class)->handle($raffle, new RaffleDetailsDto('Cesta de café', 'Nova'));

        $this->assertSame('Cesta de café', $result->prize_name);
        $this->assertSame('Nova', $raffle->fresh()->description);
    }

    public function testClearsTheDescriptionWhenItIsLeftEmpty(): void
    {
        $raffle = Raffle::factory()->create(['description' => 'Antiga']);

        app(UpdateRaffleDetailsAction::class)->handle($raffle, new RaffleDetailsDto($raffle->prize_name));

        $this->assertNull($raffle->fresh()->description);
    }

    public function testChangesOnlyTheDescriptionOfAPublishedRaffle(): void
    {
        $raffle = Raffle::factory()->active()->create(['prize_name' => 'Cesta', 'description' => 'Antiga']);

        app(UpdateRaffleDetailsAction::class)->handle($raffle, new RaffleDetailsDto('Cesta', 'Nova'));

        $this->assertSame('Nova', $raffle->fresh()->description);
    }

    public function testLocksThePrizeOfAPublishedRaffle(): void
    {
        $raffle = Raffle::factory()->active()->create(['prize_name' => 'Cesta', 'description' => 'Antiga']);

        try {
            app(UpdateRaffleDetailsAction::class)->handle($raffle, new RaffleDetailsDto('Carro', 'Nova'));

            $this->fail('The prize of a published raffle was changed.');
        } catch (RaffleFieldsLocked $exception) {
            $this->assertSame('prize_name', $exception->field());
        }

        $this->assertSame('Cesta', $raffle->fresh()->prize_name);
        $this->assertSame('Antiga', $raffle->fresh()->description);
    }

    public function testSeesThatTheRaffleWasPublishedByAConcurrentRequest(): void
    {
        $raffle = Raffle::factory()->create(['prize_name' => 'Cesta']);
        Raffle::query()->whereKey($raffle->id)->update(['status' => 'active']);

        $this->expectException(RaffleFieldsLocked::class);

        app(UpdateRaffleDetailsAction::class)->handle($raffle, new RaffleDetailsDto('Carro'));
    }

    public function testKeepsTheSlugWhenThePrizeChangesSoSharedLinksKeepWorking(): void
    {
        $raffle = Raffle::factory()->create(['slug' => 'cesta-aaaaaa', 'prize_name' => 'Cesta']);

        app(UpdateRaffleDetailsAction::class)->handle($raffle, new RaffleDetailsDto('Cesta de café'));

        $this->assertSame('cesta-aaaaaa', $raffle->fresh()->slug);
    }
}
