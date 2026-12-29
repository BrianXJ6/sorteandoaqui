<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\CreateRaffleReportAction;
use App\DTOs\Raffles\RaffleReportDto;
use App\Enums\Raffles\ReportReason;
use App\Enums\Raffles\ReportStatus;
use App\Exceptions\Raffles\RaffleNotReportable;
use App\Models\Raffle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateRaffleReportActionTest extends TestCase
{
    use RefreshDatabase;

    public function testRecordsAnOpenReportWithTheTextAndTheEmailInLowercase(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $report = $this->report($raffle, new RaffleReportDto(ReportReason::PrizeNotDelivered, '  Ganhei e o prêmio nunca chegou.  ', ' Maria@Example.COM '));

        $fresh = $report->fresh();
        $this->assertSame($raffle->id, $fresh->raffle_id);
        $this->assertSame(ReportReason::PrizeNotDelivered, $fresh->reason);
        $this->assertSame('Ganhei e o prêmio nunca chegou.', $fresh->message);
        $this->assertSame('maria@example.com', $fresh->reporter_email);
        $this->assertSame(ReportStatus::Open, $fresh->status);
        $this->assertNull($fresh->reviewed_by);
    }

    public function testTheEmailIsOptional(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $this->assertNull($this->report($raffle, new RaffleReportDto(ReportReason::Other, 'Algo estranho aqui.'))->reporter_email);
        $this->assertNull($this->report($raffle, new RaffleReportDto(ReportReason::Other, 'Algo estranho aqui.', '   '))->reporter_email);
    }

    public function testAnyRaffleThatThePublicCanSeeCanBeReported(): void
    {
        foreach ([Raffle::factory()->active(), Raffle::factory()->closed(3), Raffle::factory()->cancelled()] as $factory) {
            $raffle = $factory->create();

            $this->report($raffle, new RaffleReportDto(ReportReason::SuspectedScam, 'Parece golpe mesmo.'));

            $this->assertSame(1, $raffle->reports()->count());
        }
    }

    public function testADraftCannotBeReported(): void
    {
        $raffle = Raffle::factory()->create();

        try {
            $this->report($raffle, new RaffleReportDto(ReportReason::Other, 'Não deveria existir.'));
            $this->fail('A draft was reported.');
        } catch (RaffleNotReportable $exception) {
            $this->assertSame('report', $exception->field());
        }

        $this->assertSame(0, $raffle->reports()->count());
    }

    /**
     * Run the action under test.
     */
    private function report(Raffle $raffle, RaffleReportDto $dto): \App\Models\RaffleReport
    {
        return app(CreateRaffleReportAction::class)->handle($raffle, $dto);
    }
}
