<?php

namespace Tests\Feature\Tickets;

use App\Enums\Raffles\RaffleModality;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\RafflePrize;
use App\Models\ReceivingAccount;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PurchaseControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testShowsAReservationOfFixedNumbersWithTheNumbersAndThePixPayment(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $purchase = $this->purchase(RaffleModality::FixedNumbers, total: 100, numbers: [7, 42]);

        $this->get(route('purchases.show', $purchase->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('purchases/show')
                ->where('purchase.status', 'reserved')
                ->where('purchase.status_label', 'Reservada')
                ->where('purchase.buyer_name', 'Maria Silva')
                ->where('purchase.quantity', 2)
                ->where('purchase.amount', '10,00')
                ->where('purchase.numbers', ['07', '42'])
                ->where('purchase.numbers_after_payment', false)
                ->where('purchase.expires_at', $purchase->expires_at->toIso8601String())
                ->where('purchase.raffle.prize_name', 'Cesta de café')
                ->where('purchase.raffle.organizer', 'Padaria do Zé')
                ->where('payment.amount', '10,00')
                ->has('payment.copy_paste')
                ->has('payment.qr_svg'));
    }

    public function testHidesTheNumbersOfQuotasUntilThePurchaseIsPaid(): void
    {
        $purchase = $this->purchase(RaffleModality::RandomQuotas, total: 100, quantity: 5);

        $this->get(route('purchases.show', $purchase->token))
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchase.quantity', 5)
                ->where('purchase.numbers', [])
                ->where('purchase.numbers_after_payment', true)
                ->has('payment.copy_paste'));
    }

    public function testShowsTheNumbersOfQuotasOnceTheyWerePaidAndNoMorePayment(): void
    {
        $purchase = $this->purchase(RaffleModality::RandomQuotas, total: 100, numbers: [31, 4, 90], state: 'paid');

        $this->get(route('purchases.show', $purchase->token))
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchase.status', 'paid')
                ->where('purchase.numbers', ['04', '31', '90'])
                ->where('purchase.numbers_after_payment', false)
                ->where('purchase.expires_at', null)
                ->where('payment', null));
    }

    public function testHasNoPaymentWhileThePurchaseIsUnderReview(): void
    {
        $purchase = $this->purchase(RaffleModality::FixedNumbers, numbers: [3], state: 'underReview');

        $this->get(route('purchases.show', $purchase->token))
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchase.status', 'under_review')
                ->where('purchase.status_label', 'Em validação')
                ->where('payment', null));
    }

    public function testStillOpensAReservationThatExpiredAndOffersNoPayment(): void
    {
        $purchase = $this->purchase(RaffleModality::FixedNumbers, state: 'expired');

        $this->get(route('purchases.show', $purchase->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchase.status', 'expired')
                ->where('purchase.numbers', [])
                ->where('payment', null));
    }

    public function testShowsAReleasedPurchaseWithoutPaymentOrNumbers(): void
    {
        $purchase = $this->purchase(RaffleModality::FixedNumbers, state: 'underReview');
        $purchase->forceFill(['status' => \App\Enums\Tickets\PurchaseStatus::Released])->save();
        $purchase->tickets()->delete();

        $this->get(route('purchases.show', $purchase->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchase.status', 'released')
                ->where('purchase.status_label', 'Liberada pelo organizador')
                ->where('purchase.numbers', [])
                ->where('payment', null));
    }

    public function testNeverShowsAnotherBuyersDataOrTheNumbersTheyHold(): void
    {
        $purchase = $this->purchase(RaffleModality::FixedNumbers, numbers: [1]);
        $other = Purchase::factory()->for($purchase->raffle)->create(['buyer_name' => 'Fulano Segredo', 'buyer_email' => 'segredo@example.com']);
        Ticket::factory()->for($other)->create(['number' => 5]);

        $response = $this->get(route('purchases.show', $purchase->token))->assertOk();

        foreach (['Segredo', 'segredo@example.com', $other->token] as $secret) {
            $response->assertDontSee($secret, false);
        }
        $response->assertInertia(fn (Assert $page) => $page->where('purchase.numbers', ['1']));
    }

    public function testNeverShowsTheEmailOrThePhoneOfTheBuyer(): void
    {
        $purchase = $this->purchase(RaffleModality::FixedNumbers);
        $purchase->update(['buyer_email' => 'maria@example.com', 'buyer_phone' => '81999990000']);

        $this->get(route('purchases.show', $purchase->token))
            ->assertDontSee('maria@example.com', false)
            ->assertDontSee('81999990000', false);
    }

    public function testKeepsThePageOutOfSearchEnginesAndDoesNotLeakItsAddress(): void
    {
        $purchase = $this->purchase(RaffleModality::FixedNumbers);

        $this->get(route('purchases.show', $purchase->token))
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function testAnUnknownLinkIsNotFound(): void
    {
        $this->get('/compra/'.str_repeat('a', 40))->assertNotFound();
    }

    public function testIsReachedByTheTokenAndNeverByTheNumericId(): void
    {
        $purchase = $this->purchase(RaffleModality::FixedNumbers);

        $this->get('/compra/'.$purchase->id)->assertNotFound();
    }

    public function testStopsWhoTriesManyLinksInAMinute(): void
    {
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->get('/compra/'.str_repeat('a', 40))->assertNotFound();
        }

        $this->get('/compra/'.str_repeat('a', 40))->assertTooManyRequests();
    }

    /**
     * Create a purchase of a raffle on sale that pays a receiving account.
     *
     * @param array<int, int> $numbers
     */
    private function purchase(
        RaffleModality $modality,
        int $total = 10,
        array $numbers = [],
        int $quantity = 1,
        string $state = 'reserved',
    ): Purchase {
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);
        $account = ReceivingAccount::factory()->for($company)->default()->create();
        $raffle = Raffle::factory()->active()->for($company)->create([
            'prize_name' => 'Cesta de café',
            'modality' => $modality,
            'total_numbers' => $total,
            'number_price_cents' => 500,
            'receiving_account_id' => $account->id,
        ]);
        $count = $numbers === [] ? $quantity : count($numbers);
        $factory = Purchase::factory()->for($raffle);
        $purchase = ($state === 'reserved' ? $factory : $factory->{$state}())->create([
            'buyer_name' => 'Maria Silva',
            'quantity' => $count,
            'amount_cents' => $count * 500,
        ]);

        foreach ($numbers as $number) {
            Ticket::factory()->for($purchase)->create(['number' => $number]);
        }

        return $purchase;
    }

    public function testShowsTheResultToTheBuyerWhoWonAndCongratulatesThem(): void
    {
        $raffle = Raffle::factory()->closed(7)->create(['total_numbers' => 100]);
        $winner = $raffle->winnerPurchase;
        $winner->update(['buyer_name' => 'Joana Quaresmeira Zyrkowski']);

        $this->get(route('purchases.show', $winner->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchase.raffle.result.winning_number', '07')
                ->where('purchase.raffle.result.winner', 'Joana Z.')
                ->where('purchase.raffle.result.won', true)
                ->where('purchase.raffle.result.draw_note', 'Loteria Federal'));
    }

    public function testTellsTheBuyerWhichExtraPrizesTheirPurchaseWon(): void
    {
        $raffle = Raffle::factory()->closed(7)->create(['total_numbers' => 100]);
        $winner = Purchase::factory()->paid()->for($raffle)->create();
        $other = Purchase::factory()->paid()->for($raffle)->create();
        RafflePrize::factory()->for($raffle)->ranking(1)->create(['name' => 'Churrasqueira', 'winner_purchase_id' => $winner->id]);
        RafflePrize::factory()->for($raffle)->bonus(5)->create(['name' => 'Vale-compras', 'winner_purchase_id' => $winner->id]);
        RafflePrize::factory()->for($raffle)->bonus(6)->create(['name' => 'Fone', 'winner_purchase_id' => $other->id]);
        RafflePrize::factory()->for($raffle)->bonus(8)->create(['name' => 'Garrafa']);

        $this->get(route('purchases.show', $winner->token))
            ->assertInertia(fn (Assert $page) => $page->where('purchase.raffle.result.extra_prizes_won', ['Churrasqueira', 'Vale-compras']));
        $this->get(route('purchases.show', $other->token))
            ->assertInertia(fn (Assert $page) => $page->where('purchase.raffle.result.extra_prizes_won', ['Fone']));
    }

    public function testASaleThatIsStillOpenHasNoResultAndSoNoExtraPrizesWon(): void
    {
        $raffle = Raffle::factory()->active()->create();
        $purchase = Purchase::factory()->paid()->for($raffle)->create();
        RafflePrize::factory()->for($raffle)->bonus(5)->create(['winner_purchase_id' => $purchase->id]);

        $this->get(route('purchases.show', $purchase->token))
            ->assertInertia(fn (Assert $page) => $page->where('purchase.raffle.result', null));
    }

    public function testShowsTheResultToTheOthersWithoutExposingTheWinner(): void
    {
        $raffle = Raffle::factory()->closed(7)->create(['total_numbers' => 100]);
        $winner = $raffle->winnerPurchase;
        $winner->update(['buyer_name' => 'Joana Quaresmeira Zyrkowski', 'buyer_email' => 'joana.zyrkowski@example.com', 'buyer_phone' => '81977776666']);
        $other = Purchase::factory()->paid()->for($raffle)->create(['buyer_name' => 'Maria Silva']);

        $response = $this->get(route('purchases.show', $other->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchase.raffle.result.winning_number', '07')
                ->where('purchase.raffle.result.winner', 'Joana Z.')
                ->where('purchase.raffle.result.won', false));

        foreach (['Quaresmeira', 'Zyrkowski', 'joana.zyrkowski@example.com', '81977776666', $winner->token] as $secret) {
            $response->assertDontSee($secret, false);
        }
    }

    public function testHasNoResultWhileTheRaffleIsOnSale(): void
    {
        $purchase = $this->purchase(RaffleModality::FixedNumbers, total: 10, numbers: [1]);

        $this->get(route('purchases.show', $purchase->token))
            ->assertInertia(fn (Assert $page) => $page->where('purchase.raffle.result', null));
    }

    public function testHidesThePixAndWarnsTheBuyerWhileTheAccountOfTheOrganizerIsSuspended(): void
    {
        $raffle = Raffle::factory()->active()->for(Company::factory()->suspended())->create();
        $purchase = Purchase::factory()->for($raffle)->create();

        $this->get(route('purchases.show', $purchase->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('payment', null)
                ->where('purchase.payment_paused', true));
    }

    public function testDoesNotPauseAPurchaseThatIsAlreadyPaidWhenTheAccountIsSuspended(): void
    {
        $raffle = Raffle::factory()->active()->for(Company::factory()->suspended())->create();
        $purchase = Purchase::factory()->paid()->for($raffle)->create();

        $this->get(route('purchases.show', $purchase->token))
            ->assertInertia(fn (Assert $page) => $page
                ->where('payment', null)
                ->where('purchase.payment_paused', false)
                ->where('purchase.status', 'paid'));
    }

    public function testTheReservationOfAnActiveAccountIsNotPaused(): void
    {
        $purchase = $this->purchase(RaffleModality::FixedNumbers, total: 10, numbers: [1]);

        $this->get(route('purchases.show', $purchase->token))
            ->assertInertia(fn (Assert $page) => $page->where('purchase.payment_paused', false)->has('payment.copy_paste'));
    }

    public function testTellsTheBuyerThatTheRaffleWasCancelled(): void
    {
        $raffle = Raffle::factory()->cancelled()->create();
        $purchase = Purchase::factory()->paid()->for($raffle)->create();

        $this->get(route('purchases.show', $purchase->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchase.raffle.is_cancelled', true)
                ->where('purchase.status', 'paid')
                ->where('payment', null));
    }

    public function testARaffleThatIsOnSaleIsNotMarkedAsCancelled(): void
    {
        $purchase = $this->purchase(RaffleModality::FixedNumbers, total: 10, numbers: [1]);

        $this->get(route('purchases.show', $purchase->token))
            ->assertInertia(fn (Assert $page) => $page->where('purchase.raffle.is_cancelled', false));
    }
}
