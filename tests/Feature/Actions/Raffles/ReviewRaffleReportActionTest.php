<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\ReviewRaffleReportAction;
use App\DTOs\Raffles\ReportReviewDto;
use App\Enums\Raffles\ReportStatus;
use App\Exceptions\Raffles\ReportAlreadyReviewed;
use App\Models\Raffle;
use App\Models\RaffleReport;
use App\Models\User;
use App\Notifications\Raffles\ReportOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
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

    public function testTheReporterWhoLeftAnEmailIsToldTheOutcomeInGeneralTermsOnly(): void
    {
        Notification::fake();
        $report = RaffleReport::factory()->create(['reporter_email' => 'ana@example.com']);

        $this->review($report, User::factory()->create(), new ReportReviewDto(ReportStatus::Escalated, 'Nota interna secreta.'));

        Notification::assertSentOnDemand(ReportOutcome::class, fn (ReportOutcome $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'ana@example.com'
            && $notification->outcome === ReportStatus::Escalated
            && ! str_contains(json_encode($notification), 'secreta'));
    }

    public function testNobodyIsToldWhenThereIsNoEmailNorWhenTheAnalysisIsRefused(): void
    {
        Notification::fake();
        $noEmail = RaffleReport::factory()->create();
        $already = RaffleReport::factory()->dismissed()->create(['reporter_email' => 'bia@example.com']);

        $this->review($noEmail, User::factory()->create(), new ReportReviewDto(ReportStatus::Dismissed, 'Sem provas.'));
        try {
            $this->review($already, User::factory()->create(), new ReportReviewDto(ReportStatus::Escalated, 'Agora sim.'));
        } catch (ReportAlreadyReviewed) {
        }

        Notification::assertNothingSent();
    }

    public function testTheRaffleIsLoadedOnceNoMatterHowManyReportsAreClosedTogether(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create();
        $first = RaffleReport::factory()->for($raffle)->create(['reporter_email' => 'ana@example.com']);
        RaffleReport::factory()->for($raffle)->count(4)->create(['reporter_email' => 'bia@example.com']);

        DB::enableQueryLog();
        $this->review($first, User::factory()->create(), new ReportReviewDto(ReportStatus::Dismissed, 'Sem provas.'), true);
        $raffleQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'from `raffles`'))->count();
        DB::disableQueryLog();

        $this->assertSame(1, $raffleQueries);
    }

    public function testTheDecisionCanCloseEveryOpenReportAboutTheSameRaffleAtOnce(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create();
        $first = RaffleReport::factory()->for($raffle)->create(['reporter_email' => 'ana@example.com']);
        $second = RaffleReport::factory()->for($raffle)->create(['reporter_email' => 'bia@example.com']);
        $third = RaffleReport::factory()->for($raffle)->create();
        $reviewer = User::factory()->create();

        $this->review($first, $reviewer, new ReportReviewDto(ReportStatus::Escalated, 'Várias denúncias iguais.'), true);

        foreach ([$first, $second, $third] as $report) {
            $fresh = $report->fresh();
            $this->assertSame(ReportStatus::Escalated, $fresh->status);
            $this->assertSame($reviewer->id, $fresh->reviewed_by);
            $this->assertSame('Várias denúncias iguais.', $fresh->review_note);
        }
        Notification::assertSentOnDemandTimes(ReportOutcome::class, 2);
    }

    public function testWithoutTheOptionOnlyThatReportIsClosed(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create();
        $first = RaffleReport::factory()->for($raffle)->create();
        $other = RaffleReport::factory()->for($raffle)->create();

        $this->review($first, User::factory()->create(), new ReportReviewDto(ReportStatus::Dismissed, 'Sem provas.'));

        $this->assertSame(ReportStatus::Open, $other->fresh()->status);
    }

    public function testTheOptionNeverTouchesTheReportsOfOtherRafflesNorTheOnesAlreadyAnalyzed(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create();
        $first = RaffleReport::factory()->for($raffle)->create();
        $analyzed = RaffleReport::factory()->dismissed()->for($raffle)->create(['review_note' => 'Já analisada antes.']);
        $elsewhere = RaffleReport::factory()->create();

        $this->review($first, User::factory()->create(), new ReportReviewDto(ReportStatus::Escalated, 'Agora.'), true);

        $this->assertSame('Já analisada antes.', $analyzed->fresh()->review_note);
        $this->assertSame(ReportStatus::Dismissed, $analyzed->fresh()->status);
        $this->assertSame(ReportStatus::Open, $elsewhere->fresh()->status);
    }

    public function testThePersonWhoReportedTwiceIsToldOnlyOnce(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create();
        $first = RaffleReport::factory()->for($raffle)->create(['reporter_email' => 'ana@example.com']);
        RaffleReport::factory()->for($raffle)->create(['reporter_email' => 'ana@example.com']);
        RaffleReport::factory()->for($raffle)->create(['reporter_email' => 'ana@example.com']);

        $this->review($first, User::factory()->create(), new ReportReviewDto(ReportStatus::Dismissed, 'Sem provas.'), true);

        Notification::assertSentOnDemandTimes(ReportOutcome::class, 1);
    }

    public function testARefusedAnalysisWithTheOptionClosesNothing(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create();
        $analyzed = RaffleReport::factory()->dismissed()->for($raffle)->create();
        $open = RaffleReport::factory()->for($raffle)->create();

        try {
            $this->review($analyzed, User::factory()->create(), new ReportReviewDto(ReportStatus::Escalated, 'Agora sim.'), true);
            $this->fail('A report was analyzed twice.');
        } catch (ReportAlreadyReviewed) {
            $this->assertSame(ReportStatus::Open, $open->fresh()->status);
        }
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
    private function review(RaffleReport $report, User $reviewer, ReportReviewDto $dto, bool $everyOpenOfTheRaffle = false): RaffleReport
    {
        return app(ReviewRaffleReportAction::class)->handle($report, $reviewer, $dto, $everyOpenOfTheRaffle);
    }
}
