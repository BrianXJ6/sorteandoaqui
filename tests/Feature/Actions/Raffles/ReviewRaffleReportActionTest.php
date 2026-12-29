<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\ReviewRaffleReportAction;
use App\DTOs\Raffles\ReportReviewDto;
use App\Enums\Raffles\ReportStatus;
use App\Exceptions\Raffles\ReportAlreadyReviewed;
use App\Models\RaffleReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\TestCase;

class ReviewRaffleReportActionTest extends TestCase
{
    use RefreshDatabase;

    public function testDismissingKeepsWhoWhenAndWhy(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $report = RaffleReport::factory()->create();
        $reviewer = User::factory()->create();

        $this->review($report, $reviewer, new ReportReviewDto(ReportStatus::Dismissed, '  Sem provas.  '));

        $fresh = $report->fresh();
        $this->assertSame(ReportStatus::Dismissed, $fresh->status);
        $this->assertSame($reviewer->id, $fresh->reviewed_by);
        $this->assertSame('2027-01-15 12:00:00', $fresh->reviewed_at->toDateTimeString());
        $this->assertSame('Sem provas.', $fresh->review_note);
    }

    public function testEscalatingSendsItToTheAdmin(): void
    {
        $report = RaffleReport::factory()->create();

        $this->review($report, User::factory()->create(), new ReportReviewDto(ReportStatus::Escalated, 'Três denúncias iguais.'));

        $this->assertSame(ReportStatus::Escalated, $report->fresh()->status);
    }

    public function testAReportIsAnalyzedOnlyOnce(): void
    {
        $report = RaffleReport::factory()->dismissed()->create();
        $original = $report->fresh();

        foreach ([ReportStatus::Dismissed, ReportStatus::Escalated] as $decision) {
            try {
                $this->review($report, User::factory()->create(), new ReportReviewDto($decision, 'Mudei de ideia.'));
                $this->fail('A report was analyzed twice.');
            } catch (ReportAlreadyReviewed) {
                $this->assertSame($original->review_note, $report->fresh()->review_note);
                $this->assertSame($original->reviewed_by, $report->fresh()->reviewed_by);
            }
        }
    }

    public function testTwoPeopleAnalyzingTogetherCannotBothWin(): void
    {
        $report = RaffleReport::factory()->create();
        $stale = RaffleReport::query()->findOrFail($report->id);
        $first = User::factory()->create();

        $this->review($report, $first, new ReportReviewDto(ReportStatus::Dismissed, 'Primeiro.'));

        $this->expectException(ReportAlreadyReviewed::class);

        $this->review($stale, User::factory()->create(), new ReportReviewDto(ReportStatus::Escalated, 'Segundo.'));
    }

    public function testTheDecisionIsOneOfTheTwoThatExist(): void
    {
        $report = RaffleReport::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->review($report, User::factory()->create(), new ReportReviewDto(ReportStatus::Open, 'Nada.'));
    }

    /**
     * Run the action under test.
     */
    private function review(RaffleReport $report, User $reviewer, ReportReviewDto $dto): RaffleReport
    {
        return app(ReviewRaffleReportAction::class)->handle($report, $reviewer, $dto);
    }
}
