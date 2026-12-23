<?php

namespace Tests\Feature\Notifications\Raffles;

use App\Models\Company;
use App\Models\Raffle;
use App\Notifications\Raffles\RaffleNearTheTimeCap;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RaffleNearTheTimeCapTest extends TestCase
{
    use RefreshDatabase;

    public function testSaysHowManyDaysAreLeftAndWhenTheLimitIs(): void
    {
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));

        $mail = (new RaffleNearTheTimeCap($this->raffle('2027-01-15 12:00:00')))->toMail(new \stdClass());

        $this->assertSame('O sorteio Cesta de café será cancelado em 14 dias se não tiver resultado', $mail->subject);
        $this->assertContains('Todo sorteio tem um prazo máximo de seis meses no ar. O sorteio Cesta de café chega a esse limite em 15/07/2027.', $mail->introLines);
    }

    public function testSaysWhatHappensAtTheLimitAndWhatToDoBeforeIt(): void
    {
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));

        $mail = (new RaffleNearTheTimeCap($this->raffle('2027-01-15 12:00:00')))->toMail(new \stdClass());

        $this->assertContains('Se até lá o resultado não tiver sido registrado, ele será cancelado automaticamente, os compradores serão avisados e a devolução do dinheiro de quem pagou fica entre você e eles.', $mail->introLines);
        $this->assertContains('Registre o resultado ou cancele você mesmo antes dessa data.', $mail->introLines);
    }

    public function testNeverSaysZeroDaysOnTheLastDay(): void
    {
        $this->travelTo(Carbon::parse('2027-07-15 08:00:00'));

        $mail = (new RaffleNearTheTimeCap($this->raffle('2027-01-15 12:00:00')))->toMail(new \stdClass());

        $this->assertSame('O sorteio Cesta de café será cancelado em 1 dias se não tiver resultado', $mail->subject);
    }

    public function testLinksToTheSalesOfTheRaffle(): void
    {
        $raffle = $this->raffle('2027-01-15 12:00:00');

        $mail = (new RaffleNearTheTimeCap($raffle))->toMail(new \stdClass());

        $this->assertSame('Ver as vendas', $mail->actionText);
        $this->assertSame(route('company.raffles.sales', [$raffle->company, $raffle]), $mail->actionUrl);
    }

    public function testGoesByMailInTheQueueAndOnlyAfterTheWarningIsRecorded(): void
    {
        $notification = new RaffleNearTheTimeCap($this->raffle('2027-01-15 12:00:00'));

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }

    /**
     * Create a raffle that was published at the given moment.
     */
    private function raffle(string $publishedAt): Raffle
    {
        return Raffle::factory()->active()->for(Company::factory())->create(['prize_name' => 'Cesta de café', 'published_at' => Carbon::parse($publishedAt)]);
    }
}
