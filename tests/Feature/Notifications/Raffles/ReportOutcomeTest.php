<?php

namespace Tests\Feature\Notifications\Raffles;

use App\Enums\Raffles\ReportStatus;
use App\Models\Raffle;
use App\Notifications\Raffles\ReportOutcome;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportOutcomeTest extends TestCase
{
    use RefreshDatabase;

    public function testTellsThatAReportThatWasFiledAwayHadNoGroundsToActOn(): void
    {
        $mail = (new ReportOutcome(Raffle::factory()->active()->create(['prize_name' => 'Cesta de café']), ReportStatus::Dismissed))->toMail(new \stdClass());

        $this->assertSame('Sua denúncia foi analisada', $mail->subject);
        $this->assertContains('O Suporte analisou a sua denúncia sobre o sorteio Cesta de café.', $mail->introLines);
        $this->assertContains('Com o que temos, não encontramos motivo para agir sobre esse sorteio. Se você tiver novas informações, envie outra denúncia.', $mail->introLines);
    }

    public function testTellsThatAnEscalatedReportWentToTheAdministration(): void
    {
        $mail = (new ReportOutcome(Raffle::factory()->active()->create(), ReportStatus::Escalated))->toMail(new \stdClass());

        $this->assertContains('Encaminhamos o caso à administração da plataforma, que decide as providências.', $mail->introLines);
    }

    public function testNeverCarriesTheInternalNoteNorAnythingAboutTheAccount(): void
    {
        $mail = (new ReportOutcome(Raffle::factory()->active()->create(), ReportStatus::Escalated))->toMail(new \stdClass());

        $this->assertContains('Por privacidade, não detalhamos o que foi analisado nem o que será feito com a conta do organizador.', $mail->introLines);
        $this->assertNull($mail->actionUrl);
    }

    public function testSaysThatSomeoneElseMayHaveUsedTheAddressSinceItIsNotConfirmed(): void
    {
        $mail = (new ReportOutcome(Raffle::factory()->create(), ReportStatus::Dismissed))->toMail(new \stdClass());

        $this->assertContains('Se não foi você quem fez esta denúncia, pode ignorar este e-mail: alguém pode ter usado o seu endereço.', $mail->introLines);
    }

    public function testGoesByMailInTheQueueAfterTheCommit(): void
    {
        $notification = new ReportOutcome(Raffle::factory()->active()->create(), ReportStatus::Dismissed);

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }
}
