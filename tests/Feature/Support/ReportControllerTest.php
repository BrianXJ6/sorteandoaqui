<?php

namespace Tests\Feature\Support;

use App\Enums\Raffles\ReportStatus;
use App\Enums\Users\InternalRole;
use App\Models\Raffle;
use App\Models\RaffleReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{?InternalRole}>
     */
    public static function whoIsNotSupport(): array
    {
        return ['a user with no role' => [null], 'seller' => [InternalRole::Seller]];
    }

    /**
     * @return array<string, array{InternalRole}>
     */
    public static function whoWorksInTheSupport(): array
    {
        return ['support' => [InternalRole::Support], 'admin' => [InternalRole::Admin]];
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $report = RaffleReport::factory()->create();

        $this->get(route('support.reports.index'))->assertRedirect(route('login'));
        $this->post(route('support.reports.review', $report), ['decision' => 'dismissed', 'review_note' => 'x'])->assertRedirect(route('login'));
    }

    #[DataProvider('whoIsNotSupport')]
    public function testOthersAreTurnedAway(?InternalRole $role): void
    {
        $user = $role === null ? User::factory()->create() : User::factory()->internal($role)->create();
        $report = RaffleReport::factory()->create();

        $this->actingAs($user)->get(route('support.reports.index'))->assertNotFound();
        $this->actingAs($user)->post(route('support.reports.review', $report), ['decision' => 'dismissed', 'review_note' => 'x'])->assertNotFound();

        $this->assertSame(ReportStatus::Open, $report->fresh()->status);
    }

    #[DataProvider('whoWorksInTheSupport')]
    public function testTheQueueShowsTheOpenReportsOldestFirstWithTheReporterEmail(InternalRole $role): void
    {
        $first = RaffleReport::factory()->create(['reporter_email' => 'ana@example.com', 'message' => 'Primeira denúncia']);
        $second = RaffleReport::factory()->create();
        RaffleReport::factory()->dismissed()->create();

        $this->actingAs(User::factory()->internal($role)->create())
            ->get(route('support.reports.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('support/reports')
                ->where('filter.status', 'open')
                ->has('reports', 2)
                ->where('reports.0.id', $first->id)
                ->where('reports.0.reporter_email', 'ana@example.com')
                ->where('reports.0.reason_label', 'Suspeita de golpe')
                ->where('reports.0.can_review', true)
                ->where('reports.1.id', $second->id)
                ->has('decisions', 2));
    }

    public function testFiltersByStatusAndShowsWhoAnalyzedAndWhy(): void
    {
        $dismissed = RaffleReport::factory()->dismissed()->create();
        RaffleReport::factory()->escalated()->create();
        RaffleReport::factory()->create();

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.reports.index', ['status' => 'dismissed']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filter.status', 'dismissed')
                ->has('reports', 1)
                ->where('reports.0.id', $dismissed->id)
                ->where('reports.0.status_label', 'Arquivada')
                ->where('reports.0.review_note', 'Sem procedência.')
                ->where('reports.0.can_review', false)
                ->whereNot('reports.0.reviewed_by', null));
    }

    public function testAnUnknownStatusFallsBackToTheOpenQueue(): void
    {
        RaffleReport::factory()->create();

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.reports.index', ['status' => 'banana']))
            ->assertInertia(fn (Assert $page) => $page->where('filter.status', 'open')->has('reports', 1));
    }

    public function testEachRowHasExactlyTheFieldsOfTheQueue(): void
    {
        RaffleReport::factory()->create();

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.reports.index'))
            ->assertInertia(fn (Assert $page) => $page->where('reports.0', fn ($row) => array_keys($row->toArray()) === [
                'id', 'raffle', 'reason_label', 'message', 'reporter_email', 'status', 'status_label', 'created_at',
                'reviewed_by', 'reviewed_at', 'review_note', 'can_review',
            ] && array_keys((array) $row['raffle']) === ['id', 'prize_name', 'slug', 'status_label', 'company_name', 'company_slug', 'company_status_label', 'open_reports']));
    }

    public function testRecordsTheAnalysis(): void
    {
        $report = RaffleReport::factory()->create();
        $reviewer = User::factory()->internal(InternalRole::Support)->create();

        $this->actingAs($reviewer)
            ->from('/suporte/denuncias')
            ->post(route('support.reports.review', $report), ['decision' => 'escalated', 'review_note' => 'Três denúncias iguais.'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/suporte/denuncias');

        $fresh = $report->fresh();
        $this->assertSame(ReportStatus::Escalated, $fresh->status);
        $this->assertSame($reviewer->id, $fresh->reviewed_by);
        $this->assertSame('Três denúncias iguais.', $fresh->review_note);
    }

    public function testOnlyTheAdminIsOfferedTheWayToTheAccountOfAnEscalatedReport(): void
    {
        $report = RaffleReport::factory()->escalated()->create();

        $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())
            ->get(route('support.reports.index', ['status' => 'escalated']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManageAccounts', true)
                ->where('reports.0.raffle.company_slug', $report->raffle->company->slug));
        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.reports.index', ['status' => 'escalated']))
            ->assertInertia(fn (Assert $page) => $page->where('canManageAccounts', false));
    }

    public function testTheQueueSaysHowManyOpenReportsEachRaffleHas(): void
    {
        $raffle = Raffle::factory()->active()->create();
        RaffleReport::factory()->count(3)->for($raffle)->create();
        RaffleReport::factory()->dismissed()->for($raffle)->create();
        $alone = RaffleReport::factory()->create();

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.reports.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('reports.0.raffle.open_reports', 3)
                ->where('reports.2.raffle.open_reports', 3)
                ->where('reports.3.id', $alone->id)->where('reports.3.raffle.open_reports', 1));
    }

    public function testTheCheckboxClosesEveryOpenReportOfTheRaffleAndOnlyThatBoxDoes(): void
    {
        $raffle = Raffle::factory()->active()->create();
        $reports = RaffleReport::factory()->count(3)->for($raffle)->create();
        $support = User::factory()->internal(InternalRole::Support)->create();

        $this->actingAs($support)->post(route('support.reports.review', $reports[0]), ['decision' => 'dismissed', 'review_note' => 'Sem provas.', 'apply_to_raffle' => '0']);
        $this->assertSame(2, $raffle->reports()->where('status', 'open')->count());

        $this->actingAs($support)->post(route('support.reports.review', $reports[1]), ['decision' => 'escalated', 'review_note' => 'Em grupo.', 'apply_to_raffle' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(0, $raffle->reports()->where('status', 'open')->count());
        $this->assertSame('Em grupo.', $reports[2]->fresh()->review_note);
    }

    public function testRefusesAnOptionThatIsNotYesOrNo(): void
    {
        $report = RaffleReport::factory()->create();

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->post(route('support.reports.review', $report), ['decision' => 'dismissed', 'review_note' => 'x', 'apply_to_raffle' => 'talvez'])
            ->assertSessionHasErrors(['apply_to_raffle' => 'O campo aplicar a todas as denúncias do sorteio deve ser verdadeiro ou falso.']);
    }

    public function testRefusesAnotherDecisionAndAMissingOrLongNote(): void
    {
        $report = RaffleReport::factory()->create();
        $support = User::factory()->internal(InternalRole::Support)->create();
        $url = route('support.reports.review', $report);

        $this->actingAs($support)->post($url, ['decision' => 'open', 'review_note' => 'x'])->assertSessionHasErrors('decision');
        $this->actingAs($support)->post($url, ['decision' => 'banana', 'review_note' => 'x'])->assertSessionHasErrors('decision');
        $this->actingAs($support)->post($url, ['decision' => 'dismissed', 'review_note' => ''])->assertSessionHasErrors('review_note');
        $this->actingAs($support)->post($url, ['decision' => 'dismissed', 'review_note' => str_repeat('a', 501)])->assertSessionHasErrors('review_note');
        $this->actingAs($support)->post($url, ['decision' => 'dismissed', 'review_note' => str_repeat('a', 500)])->assertSessionHasNoErrors();

        $this->assertSame(ReportStatus::Dismissed, $report->fresh()->status);
    }

    public function testAReportAlreadyAnalyzedExplainsItself(): void
    {
        $report = RaffleReport::factory()->dismissed()->create();

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->post(route('support.reports.review', $report), ['decision' => 'escalated', 'review_note' => 'Agora sim.'])
            ->assertSessionHasErrors(['report' => 'Esta denúncia já foi analisada.']);

        $this->assertSame(ReportStatus::Dismissed, $report->fresh()->status);
    }
}
