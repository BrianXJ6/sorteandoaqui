<?php

namespace Tests\Feature\Raffles;

use App\Enums\Raffles\ReportReason;
use App\Models\Raffle;
use App\Models\RaffleReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RaffleReportControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testAnyoneReportsARaffleWithNoAccount(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $this->post(route('raffles.reports.store', $raffle->slug), [
            'reason' => 'prize_not_delivered',
            'message' => 'Ganhei há um mês e nada.',
            'reporter_email' => 'ana@example.com',
        ])->assertSessionHasNoErrors()->assertRedirect(route('raffles.public', $raffle->slug));

        $report = $raffle->reports()->sole();
        $this->assertSame(ReportReason::PrizeNotDelivered, $report->reason);
        $this->assertSame('ana@example.com', $report->reporter_email);
    }

    public function testThePublicPageOffersTheReasonsToChooseFrom(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $this->get(route('raffles.public', $raffle->slug))
            ->assertInertia(fn (Assert $page) => $page->has('reportReasons', 4)->where('reportReasons.0', ['value' => 'prize_not_delivered', 'label' => 'O prêmio não foi entregue']));
    }

    public function testRefusesAMissingReasonAShortMessageAndABadEmail(): void
    {
        $raffle = Raffle::factory()->active()->create();
        $url = route('raffles.reports.store', $raffle->slug);

        $this->post($url, ['message' => 'Mensagem boa o bastante.'])->assertSessionHasErrors('reason');
        $this->post($url, ['reason' => 'sometime', 'message' => 'Mensagem boa o bastante.'])->assertSessionHasErrors('reason');
        $this->post($url, ['reason' => 'other', 'message' => 'curta'])->assertSessionHasErrors('message');
        $this->post($url, ['reason' => 'other', 'message' => str_repeat('a', 1001)])->assertSessionHasErrors('message');
        $this->post($url, ['reason' => 'other', 'message' => 'Mensagem boa o bastante.', 'reporter_email' => 'nao-e-email'])->assertSessionHasErrors('reporter_email');

        $this->assertSame(0, RaffleReport::query()->count());
    }

    public function testTheLimitsOfTheMessageAreAcceptedOnTheEdge(): void
    {
        $raffle = Raffle::factory()->active()->create();
        $url = route('raffles.reports.store', $raffle->slug);

        $this->post($url, ['reason' => 'other', 'message' => str_repeat('a', 10)])->assertSessionHasNoErrors();
        $this->post($url, ['reason' => 'other', 'message' => str_repeat('b', 1000)])->assertSessionHasNoErrors();

        $this->assertSame(2, $raffle->reports()->count());
    }

    public function testADraftHasNoPageToReportFrom(): void
    {
        $raffle = Raffle::factory()->create();

        $this->post(route('raffles.reports.store', $raffle->slug), ['reason' => 'other', 'message' => 'Mensagem boa o bastante.'])
            ->assertSessionHasErrors('report');

        $this->assertSame(0, $raffle->reports()->count());
    }

    public function testAnUnknownAddressIsNotFound(): void
    {
        $this->post(route('raffles.reports.store', 'nao-existe'), ['reason' => 'other', 'message' => 'Mensagem boa o bastante.'])->assertNotFound();
    }

    public function testOneAddressCannotFloodTheSupport(): void
    {
        RateLimiter::clear('reports'.'127.0.0.1');
        $raffle = Raffle::factory()->active()->create();
        $url = route('raffles.reports.store', $raffle->slug);
        $data = ['reason' => 'other', 'message' => 'Mensagem boa o bastante.'];

        foreach (range(1, 5) as $ignored) {
            $this->post($url, $data)->assertSessionHasNoErrors();
        }
        $this->post($url, $data)->assertStatus(429);

        $this->assertSame(5, $raffle->reports()->count());
    }
}
