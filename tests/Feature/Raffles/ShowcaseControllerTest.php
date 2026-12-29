<?php

namespace Tests\Feature\Raffles;

use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\RafflePhoto;
use App\Models\ReceivingAccount;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ShowcaseControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testIsOpenToAnyoneWithoutAnAccount(): void
    {
        $this->get(route('raffles.showcase'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('raffles/showcase')->where('raffles', []));
    }

    public function testLivesAtTheReadableAddress(): void
    {
        $this->assertSame(url('/sorteios'), route('raffles.showcase'));
        $this->get('/sorteios')->assertOk();
    }

    public function testListsTheRafflesThatAreOnSaleAndListed(): void
    {
        Raffle::factory()->active()->for(Company::factory()->state(['name' => 'Padaria do Zé']))->create(['prize_name' => 'Cesta de café', 'number_price_cents' => 550, 'total_numbers' => 10]);

        $this->get(route('raffles.showcase'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('raffles', 1)
                ->where('raffles.0.prize_name', 'Cesta de café')
                ->where('raffles.0.organizer', 'Padaria do Zé')
                ->where('raffles.0.number_price', '5,50')
                ->where('raffles.0.total_numbers', 10)
                ->where('raffles.0.available', 10)
                ->where('raffles.0.percent_sold', 0));
    }

    public function testEachCardHasTheCoverPhotoOrNone(): void
    {
        Storage::fake();
        $with = Raffle::factory()->active()->create(['prize_name' => 'Com foto']);
        RafflePhoto::factory()->for($with)->create(['path' => 'raffles/1/capa.jpg']);
        RafflePhoto::factory()->for($with)->create(['path' => 'raffles/1/outra.jpg']);
        $without = Raffle::factory()->active()->create(['prize_name' => 'Sem foto']);

        $this->get(route('raffles.showcase'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffles.0.prize_name', $without->prize_name)->where('raffles.0.photo_url', null)
                ->where('raffles.1.prize_name', $with->prize_name)->where('raffles.1.photo_url', Storage::url('raffles/1/capa.jpg')));
    }

    public function testLeavesOutWhatIsNotOnSaleOrWasKeptOutByTheOrganizer(): void
    {
        Raffle::factory()->active()->create(['prize_name' => 'No ar']);
        Raffle::factory()->create(['prize_name' => 'Rascunho']);
        Raffle::factory()->closed()->create(['prize_name' => 'Encerrado']);
        Raffle::factory()->active()->create(['prize_name' => 'Nao listado', 'is_listed' => false]);

        $this->get(route('raffles.showcase'))
            ->assertInertia(fn (Assert $page) => $page->has('raffles', 1)->where('raffles.0.prize_name', 'No ar'));
    }

    public function testLeavesOutTheRafflesOfAnAccountThatWasSuspendedOrBlocked(): void
    {
        Raffle::factory()->active()->create(['prize_name' => 'No ar']);
        Raffle::factory()->active()->for(Company::factory()->suspended())->create(['prize_name' => 'Conta suspensa']);
        Raffle::factory()->active()->for(Company::factory()->blocked())->create(['prize_name' => 'Conta bloqueada']);

        $this->get(route('raffles.showcase'))
            ->assertInertia(fn (Assert $page) => $page->has('raffles', 1)->where('raffles.0.prize_name', 'No ar'));
    }

    public function testAUnlistedRaffleStillOpensByItsLink(): void
    {
        $raffle = Raffle::factory()->active()->create(['is_listed' => false]);

        $this->get(route('raffles.public', $raffle->slug))->assertOk();
    }

    public function testShowsTheNewestPublishedFirst(): void
    {
        Raffle::factory()->active()->create(['prize_name' => 'Antigo', 'published_at' => Carbon::parse('2027-01-01 10:00:00')]);
        Raffle::factory()->active()->create(['prize_name' => 'Novo', 'published_at' => Carbon::parse('2027-01-03 10:00:00')]);
        Raffle::factory()->active()->create(['prize_name' => 'Do meio', 'published_at' => Carbon::parse('2027-01-02 10:00:00')]);

        $this->get(route('raffles.showcase'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffles.0.prize_name', 'Novo')
                ->where('raffles.1.prize_name', 'Do meio')
                ->where('raffles.2.prize_name', 'Antigo'));
    }

    public function testShowsHowTheRaffleIsSellingAndLinksToItsPage(): void
    {
        $raffle = Raffle::factory()->active()->create(['total_numbers' => 10]);
        $paid = Purchase::factory()->paid()->for($raffle)->create(['quantity' => 3]);
        foreach ([0, 1, 2] as $number) {
            Ticket::factory()->for($paid)->create(['number' => $number]);
        }
        Purchase::factory()->for($raffle)->create(['quantity' => 2]);

        $this->get(route('raffles.showcase'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffles.0.url', route('raffles.public', $raffle->slug))
                ->where('raffles.0.percent_sold', 30)
                ->where('raffles.0.available', 5));
    }

    public function testEachCardHasExactlyTheFieldsOfThePublicAndNothingAboutBuyersOrMoney(): void
    {
        Raffle::factory()->active()->create();

        $this->get(route('raffles.showcase'))
            ->assertInertia(fn (Assert $page) => $page->where('raffles.0', fn ($card) => array_keys($card->toArray()) === [
                'prize_name', 'organizer', 'photo_url', 'url', 'number_price', 'modality_label', 'total_numbers', 'available', 'percent_sold', 'expected_draw_date',
            ]));
    }

    public function testNeverLeaksWhoBoughtOrHowToPayTheOrganizer(): void
    {
        $account = ReceivingAccount::factory()->default()->create(['pix_key' => '529.982.247-25', 'holder_name' => 'Titular Reservado']);
        $raffle = Raffle::factory()->active()->for($account->company)->create(['receiving_account_id' => $account->id]);
        $purchase = Purchase::factory()->paid()->for($raffle)->create([
            'buyer_name' => 'Fulano Zyrkowski',
            'buyer_email' => 'fulano.zyrkowski@example.com',
            'buyer_phone' => '81999990000',
        ]);

        $response = $this->get(route('raffles.showcase'))->assertOk();

        foreach (['529.982.247-25', 'Titular Reservado', 'Zyrkowski', 'fulano.zyrkowski@example.com', '81999990000', $purchase->token] as $secret) {
            $response->assertDontSee($secret, false);
        }
    }

    public function testPaginatesTwelveAtATime(): void
    {
        Raffle::factory()->active()->count(13)->create();

        $this->get(route('raffles.showcase'))
            ->assertInertia(fn (Assert $page) => $page->has('raffles', 12)->where('pagination.last_page', 2)->where('pagination.next_url', fn ($url) => str_contains($url, 'page=2')));

        $this->get(route('raffles.showcase', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page->has('raffles', 1)->where('pagination.current_page', 2));
    }

    public function testLeavesOutACancelledRaffle(): void
    {
        Raffle::factory()->active()->create(['prize_name' => 'No ar']);
        Raffle::factory()->cancelled()->create(['prize_name' => 'Cancelado']);

        $this->get(route('raffles.showcase'))
            ->assertInertia(fn (Assert $page) => $page->has('raffles', 1)->where('raffles.0.prize_name', 'No ar'));
    }
}
