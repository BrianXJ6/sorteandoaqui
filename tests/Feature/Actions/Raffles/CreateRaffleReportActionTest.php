<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\CreateRaffleReportAction;
use App\DTOs\Raffles\RaffleReportDto;
use App\Enums\Raffles\ReportReason;
use App\Enums\Raffles\ReportStatus;
use App\Exceptions\Raffles\RaffleNotReportable;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Notifications\Raffles\RaffleWasReported;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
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

    public function testTheOrganizerIsToldWithTheReasonOnlyAndNotWhatTheVisitorWroteNorWho(): void
    {
        Notification::fake();
        $company = Company::factory()->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;
        $collaborator = CompanyMember::factory()->for($company)->create()->user;
        $stranger = CompanyMember::factory()->create()->user;
        $raffle = Raffle::factory()->active()->for($company)->create();

        $report = $this->report($raffle, new RaffleReportDto(ReportReason::SuspectedScam, 'Segredo da denúncia que não vai ao organizador.', 'ana@example.com'));

        foreach ([$owner, $collaborator] as $member) {
            Notification::assertSentTo($member, RaffleWasReported::class, fn (RaffleWasReported $notification): bool => $notification->reasonLabel === 'Suspeita de golpe'
                && ! str_contains(json_encode($notification), 'Segredo')
                && ! str_contains(json_encode($notification), 'ana@example.com'));
        }
        Notification::assertNotSentTo($stranger, RaffleWasReported::class);
        $this->assertNotNull($report->fresh()->organizer_notified_at);
    }

    public function testOnlyOneNoticeADayForEachRaffle(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $company = Company::factory()->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;
        $raffle = Raffle::factory()->active()->for($company)->create();
        $dto = new RaffleReportDto(ReportReason::Other, 'Mensagem boa o bastante.');

        $first = $this->report($raffle, $dto);
        $second = $this->report($raffle, $dto);
        $this->travelTo(Carbon::parse('2027-01-16 11:59:59'));
        $third = $this->report($raffle, $dto);
        $this->travelTo(Carbon::parse('2027-01-16 12:00:01'));
        $fourth = $this->report($raffle, $dto);

        Notification::assertSentToTimes($owner, RaffleWasReported::class, 2);
        $this->assertNotNull($first->fresh()->organizer_notified_at);
        $this->assertNull($second->fresh()->organizer_notified_at);
        $this->assertNull($third->fresh()->organizer_notified_at);
        $this->assertNotNull($fourth->fresh()->organizer_notified_at);
    }

    public function testEachRaffleHasItsOwnDailyNotice(): void
    {
        Notification::fake();
        $company = Company::factory()->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;
        $dto = new RaffleReportDto(ReportReason::Other, 'Mensagem boa o bastante.');

        $this->report(Raffle::factory()->active()->for($company)->create(), $dto);
        $this->report(Raffle::factory()->active()->for($company)->create(), $dto);

        Notification::assertSentToTimes($owner, RaffleWasReported::class, 2);
    }

    public function testACompanyThatCannotOperateIsNotToldButTheReportIsKept(): void
    {
        Notification::fake();
        $company = Company::factory()->suspended()->create();
        CompanyMember::factory()->owner()->for($company)->create();
        $raffle = Raffle::factory()->active()->for($company)->create();

        $report = $this->report($raffle, new RaffleReportDto(ReportReason::Other, 'Mensagem boa o bastante.'));

        Notification::assertNothingSent();
        $this->assertNull($report->fresh()->organizer_notified_at);
        $this->assertSame(1, $raffle->reports()->count());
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
