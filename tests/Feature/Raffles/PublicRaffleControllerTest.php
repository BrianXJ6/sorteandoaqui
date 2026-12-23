<?php

namespace Tests\Feature\Raffles;

use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicRaffleControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testShowsARaffleThatIsOnSaleToAnyone(): void
    {
        $raffle = Raffle::factory()->active()->create(['prize_name' => 'Cesta de café']);

        $this->get(route('raffles.public', $raffle->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/public')
                ->where('preview', false)
                ->where('raffle.slug', $raffle->slug)
                ->where('raffle.prize_name', 'Cesta de café')
                ->where('raffle.organizer', $raffle->company->name)
                ->has('raffle.progress')
                ->has('raffle.numbers', 10));
    }

    public function testLivesAtTheReadableAddressOfTheRaffle(): void
    {
        $raffle = Raffle::factory()->active()->create(['slug' => 'cesta-de-cafe-k3x9ab']);

        $this->assertSame(url('/sorteio/cesta-de-cafe-k3x9ab'), route('raffles.public', $raffle->slug));
        $this->get('/sorteio/cesta-de-cafe-k3x9ab')->assertOk();
    }

    public function testShowsTheSameToASignedInUser(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('raffles.public', $raffle->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('raffles/public'));
    }

    public function testDoesNotExistForThePublicWhileTheRaffleIsADraft(): void
    {
        $draft = Raffle::factory()->create();

        $this->get(route('raffles.public', $draft->slug))->assertNotFound();
    }

    public function testAnUnknownAddressIsNotFound(): void
    {
        $this->get('/sorteio/nao-existe-abc123')->assertNotFound();
    }

    public function testIsReachedBySlugAndNeverByTheNumericId(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $this->get('/sorteio/'.$raffle->id)->assertNotFound();
    }

    public function testNeverLeaksWhoBoughtOrHoldsANumber(): void
    {
        $raffle = Raffle::factory()->active()->create();
        $purchase = Purchase::factory()->for($raffle)->create([
            'buyer_name' => 'Fulano Segredo',
            'buyer_email' => 'segredo@example.com',
            'buyer_phone' => '81999990000',
        ]);
        Ticket::factory()->for($purchase)->create(['number' => 3]);

        $response = $this->get(route('raffles.public', $raffle->slug))->assertOk();

        foreach (['Segredo', 'segredo@example.com', '81999990000', $purchase->token] as $secret) {
            $response->assertDontSee($secret, false);
        }
    }

    public function testDoesNotShowTheReceivingAccountOfTheOrganizer(): void
    {
        $account = ReceivingAccount::factory()->default()->create(['pix_key' => '529.982.247-25', 'holder_name' => 'Titular Reservado']);
        $raffle = Raffle::factory()->active()->for($account->company)->create(['receiving_account_id' => $account->id]);

        $this->get(route('raffles.public', $raffle->slug))
            ->assertOk()
            ->assertDontSee('529.982.247-25', false)
            ->assertDontSee('Titular Reservado', false);
    }

    public function testTellsThePageInWhichStateTheRaffleIs(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $this->get(route('raffles.public', $raffle->slug))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.status', 'active'));
    }

    public function testKeepsAClosedRaffleOnItsAddressSoTheResultCanBeSeen(): void
    {
        $raffle = Raffle::factory()->closed()->create(['prize_name' => 'Cesta de café']);

        $this->get(route('raffles.public', $raffle->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/public')
                ->where('preview', false)
                ->where('raffle.status', 'closed')
                ->where('raffle.prize_name', 'Cesta de café'));
    }

    public function testShowsTheResultOfAClosedRaffleToAnyoneWithoutExposingTheWinner(): void
    {
        $raffle = Raffle::factory()->closed(3)->create();
        $raffle->winnerPurchase->update(['buyer_name' => 'Joana Quaresmeira Zyrkowski', 'buyer_email' => 'joana.zyrkowski@example.com', 'buyer_phone' => '81977776666']);

        $response = $this->get(route('raffles.public', $raffle->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffle.result.winning_number', '3')
                ->where('raffle.result.winner', 'Joana Z.')
                ->where('raffle.result.draw_note', 'Loteria Federal')
                ->has('raffle.result.drawn_on'));

        foreach (['Quaresmeira', 'Zyrkowski', 'joana.zyrkowski@example.com', '81977776666', $raffle->winnerPurchase->token] as $secret) {
            $response->assertDontSee($secret, false);
        }
    }

    public function testHasNoResultWhileTheRaffleIsOnSale(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $this->get(route('raffles.public', $raffle->slug))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.result', null));
    }

    public function testTheLinkStillOpensButTheRaffleIsUnavailableWhileTheAccountIsSuspended(): void
    {
        $raffle = Raffle::factory()->active()->for(Company::factory()->suspended())->create();

        $this->get(route('raffles.public', $raffle->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/public')
                ->where('raffle.status', 'unavailable')
                ->where('raffle.result', null));
    }

    public function testAPageOfACancelledRaffleStillOpensAndSaysSo(): void
    {
        $raffle = Raffle::factory()->cancelled()->create(['prize_name' => 'Cesta de café']);

        $this->get(route('raffles.public', $raffle->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/public')
                ->where('raffle.status', 'cancelled')
                ->where('raffle.result', null));
    }
}
