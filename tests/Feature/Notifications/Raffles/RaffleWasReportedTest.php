<?php

namespace Tests\Feature\Notifications\Raffles;

use App\Models\Raffle;
use App\Notifications\Raffles\RaffleWasReported;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RaffleWasReportedTest extends TestCase
{
    use RefreshDatabase;

    public function testSaysWhichRaffleWasReportedAndWhyAndNothingElse(): void
    {
        $raffle = Raffle::factory()->active()->create(['prize_name' => 'Cesta de café']);

        $mail = (new RaffleWasReported($raffle, 'Suspeita de golpe'))->toMail(new \stdClass());

        $this->assertSame('O sorteio Cesta de café recebeu uma denúncia', $mail->subject);
        $this->assertContains('Alguém denunciou o seu sorteio Cesta de café pelo motivo: Suspeita de golpe.', $mail->introLines);
        $this->assertContains('O Suporte da plataforma vai analisar a denúncia. Você não precisa responder a ela.', $mail->introLines);
    }

    public function testLinksToTheSalesOfTheRaffle(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $mail = (new RaffleWasReported($raffle, 'Outro motivo'))->toMail(new \stdClass());

        $this->assertSame(route('company.raffles.sales', [$raffle->company, $raffle]), $mail->actionUrl);
    }

    public function testGoesByMailInTheQueueAfterTheCommit(): void
    {
        $notification = new RaffleWasReported(Raffle::factory()->active()->create(), 'x');

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }
}
