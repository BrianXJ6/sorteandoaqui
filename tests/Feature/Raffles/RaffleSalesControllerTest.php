<?php

namespace Tests\Feature\Raffles;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\RafflePrize;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RaffleSalesControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testShowsTheProgressWithTheMoneyCollectedAndThePaymentsToCheck(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle(total: 10, price: 500);
        Purchase::factory()->paid()->for($raffle)->create(['quantity' => 3, 'amount_cents' => 1_500]);
        Purchase::factory()->paid()->for($raffle)->create(['quantity' => 1, 'amount_cents' => 500]);
        Purchase::factory()->underReview()->for($raffle)->create(['quantity' => 2, 'amount_cents' => 1_000]);
        Purchase::factory()->for($raffle)->create(['quantity' => 1, 'amount_cents' => 500]);
        Purchase::factory()->expired()->for($raffle)->create(['quantity' => 5, 'amount_cents' => 2_500]);

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/sales')
                ->where('progress.sold', 4)
                ->where('progress.held', 3)
                ->where('progress.available', 3)
                ->where('progress.percent_sold', 40)
                ->where('progress.collected', '20,00')
                ->where('progress.to_check', 1));
    }

    public function testListsThePurchasesNewestFirstWithTheContactOfTheBuyerAndWhatCanBeDone(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();
        $reserved = Purchase::factory()->for($raffle)->create(['buyer_name' => 'Ana', 'buyer_email' => 'ana@example.com', 'buyer_phone' => '81999990000']);
        $review = Purchase::factory()->underReview()->for($raffle)->create(['buyer_name' => 'Bia']);
        $paid = Purchase::factory()->paid()->for($raffle)->create(['buyer_name' => 'Caio']);
        Ticket::factory()->for($paid)->create(['number' => 4]);

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('purchases', 3)
                ->where('purchases.0.id', $paid->id)
                ->where('purchases.0.numbers', ['4'])
                ->where('purchases.0.can_confirm', false)
                ->where('purchases.0.can_reject', false)
                ->where('purchases.0.can_release', false)
                ->where('purchases.1.id', $review->id)
                ->where('purchases.1.can_confirm', true)
                ->where('purchases.1.can_reject', true)
                ->where('purchases.1.can_release', false)
                ->where('purchases.2.id', $reserved->id)
                ->where('purchases.2.buyer_email', 'ana@example.com')
                ->where('purchases.2.buyer_phone', '81999990000')
                ->where('purchases.2.can_confirm', true)
                ->where('purchases.2.can_reject', false)
                ->where('purchases.2.can_release', true));
    }

    public function testOffersTheRefundOnlyForAPaidPurchaseOfARaffleOnSaleOrCancelled(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();
        $paid = Purchase::factory()->paid()->for($raffle)->create();
        $refunded = Purchase::factory()->refunded()->for($raffle)->create();
        $review = Purchase::factory()->underReview()->for($raffle)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchases.0.id', $review->id)->where('purchases.0.can_refund', false)
                ->where('purchases.1.id', $refunded->id)->where('purchases.1.can_refund', false)->where('purchases.1.status_label', 'Estornada')
                ->where('purchases.2.id', $paid->id)->where('purchases.2.can_refund', true));

        $raffle->forceFill(['status' => RaffleStatus::Cancelled, 'cancelled_at' => now()])->save();
        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('purchases.2.can_refund', true));

        $closed = Raffle::factory()->closed(3)->for($company)->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 10]);
        $loser = Purchase::factory()->paid()->for($closed)->create();
        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $closed]))
            ->assertInertia(fn (Assert $page) => $page->where('purchases.0.id', $loser->id)->where('purchases.0.can_refund', false));
    }

    public function testRefundedPurchasesDoNotCountAsCollectedNorAsSold(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();
        Purchase::factory()->paid()->for($raffle)->create(['quantity' => 1, 'amount_cents' => 500]);
        Purchase::factory()->refunded()->for($raffle)->create(['quantity' => 4, 'amount_cents' => 2_000]);

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('progress.collected', '5,00')->where('progress.sold', 1));
    }

    public function testNeverShowsTheSecretTokenOfAPurchase(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->for($raffle)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle]))
            ->assertDontSee($purchase->token, false);
    }

    public function testListsOnlyThePurchasesOfThisRaffle(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();
        Purchase::factory()->for($raffle)->create();
        Purchase::factory()->create(['buyer_name' => 'De outro sorteio']);

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->has('purchases', 1))
            ->assertDontSee('De outro sorteio', false);
    }

    public function testNarrowsTheListToThePaymentsToCheck(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();
        Purchase::factory()->for($raffle)->create();
        $review = Purchase::factory()->underReview()->for($raffle)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle, 'status' => 'under_review']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('purchases', 1)
                ->where('purchases.0.id', $review->id)
                ->where('filter', 'under_review'));
    }

    public function testIgnoresAFilterThatIsNotAStatus(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();
        Purchase::factory()->count(2)->for($raffle)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle, 'status' => 'whatever']))
            ->assertInertia(fn (Assert $page) => $page->has('purchases', 2)->where('filter', null));
    }

    public function testPagesTheListWith25PurchasesEach(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle(total: 100);
        Purchase::factory()->count(30)->for($raffle)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('purchases', 25)
                ->where('pagination.current_page', 1)
                ->where('pagination.last_page', 2)
                ->where('pagination.previous_url', null)
                ->whereNot('pagination.next_url', null));

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle, 'page' => 2]))
            ->assertInertia(fn (Assert $page) => $page->has('purchases', 5)->where('pagination.current_page', 2));
    }

    public function testGivesTheLinkToShareAndItsQrCodeOnceTheRaffleIsOnSale(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffle.is_on_sale', true)
                ->where('raffle.public_url', route('raffles.public', $raffle->slug))
                ->where('raffle.qr_svg', fn (string $svg) => str_starts_with($svg, '<svg')));
    }

    public function testHasNoLinkWhileTheRaffleIsADraft(): void
    {
        $member = CompanyMember::factory()->create();
        $draft = Raffle::factory()->for($member->company)->create();

        $this->actingAs($member->user)
            ->get(route('company.raffles.sales', [$member->company, $draft]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffle.is_on_sale', false)
                ->where('raffle.public_url', null)
                ->where('raffle.qr_svg', null)
                ->has('purchases', 0));
    }

    public function testHasNoProgressWhileTheNumbersAreNotSet(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->firstStepOnly()->for($member->company)->create();

        $this->actingAs($member->user)
            ->get(route('company.raffles.sales', [$member->company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('progress', null));
    }

    public function testAllowsACollaboratorToFollowTheSales(): void
    {
        $company = Company::factory()->create();
        $collaborator = CompanyMember::factory()->for($company)->create()->user;
        $raffle = Raffle::factory()->active()->for($company)->create();

        $this->actingAs($collaborator)->get(route('company.raffles.sales', [$company, $raffle]))->assertOk();
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $this->get(route('company.raffles.sales', [$raffle->company, $raffle]))->assertRedirect(route('login'));
    }

    public function testHidesTheSalesFromAUserWhoDoesNotBelongToTheCompany(): void
    {
        $raffle = Raffle::factory()->active()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('company.raffles.sales', [$raffle->company, $raffle]))
            ->assertNotFound();
    }

    public function testDoesNotReachTheSalesOfARaffleOfAnotherCompany(): void
    {
        [$user, $company] = $this->setUpRaffle();
        $foreign = Raffle::factory()->active()->create();

        $this->actingAs($user)->get(route('company.raffles.sales', [$company, $foreign]))->assertNotFound();
    }

    /**
     * Create a member of a company with a raffle on sale.
     *
     * @return array{User, Company, Raffle}
     */
    private function setUpRaffle(int $total = 10, int $price = 500): array
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->active()->for($member->company)->create([
            'modality' => RaffleModality::FixedNumbers,
            'total_numbers' => $total,
            'number_price_cents' => $price,
        ]);

        return [$member->user, $member->company, $raffle];
    }

    public function testGivesTheOrganizerTheWinnerInFullOnceTheRaffleIsClosed(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->closed(3)->for($member->company)->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 10]);
        $raffle->winnerPurchase->update(['buyer_name' => 'Joana Quaresmeira Zyrkowski', 'buyer_email' => 'joana.zyrkowski@example.com', 'buyer_phone' => '81977776666']);

        $this->actingAs($member->user)
            ->get(route('company.raffles.sales', [$member->company, $raffle]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('result.winning_number', '3')
                ->where('result.winner', ['name' => 'Joana Quaresmeira Zyrkowski', 'email' => 'joana.zyrkowski@example.com', 'phone' => '81977776666'])
                ->where('result.draw_note', 'Loteria Federal')
                ->has('result.drawn_on')
                ->where('raffle.is_on_sale', false)
                ->where('raffle.public_url', route('raffles.public', $raffle->slug))
                ->where('raffle.qr_svg', null));
    }

    public function testGivesTheOrganizerWhoWonEachExtraPrizeInFullAndWhichOnesNobodyWon(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->closed(3)->for($member->company)->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 100]);
        $ana = Purchase::factory()->paid()->for($raffle)->create(['buyer_name' => 'Ana Souza', 'buyer_email' => 'ana@example.com', 'buyer_phone' => '81911112222']);
        RafflePrize::factory()->for($raffle)->bonus(7)->create(['name' => 'Vale-compras', 'winner_purchase_id' => $ana->id]);
        RafflePrize::factory()->for($raffle)->bonus(8)->create(['name' => 'Fone']);
        RafflePrize::factory()->for($raffle)->ranking(1)->create(['name' => 'Churrasqueira', 'winner_purchase_id' => $ana->id]);
        RafflePrize::factory()->for($raffle)->ranking(2)->create(['name' => 'Cafeteira']);

        $this->actingAs($member->user)
            ->get(route('company.raffles.sales', [$member->company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('result.extra_prizes', [
                ['label' => 'Número 07', 'name' => 'Vale-compras', 'winner' => ['name' => 'Ana Souza', 'email' => 'ana@example.com', 'phone' => '81911112222']],
                ['label' => 'Número 08', 'name' => 'Fone', 'winner' => null],
                ['label' => '1º lugar', 'name' => 'Churrasqueira', 'winner' => ['name' => 'Ana Souza', 'email' => 'ana@example.com', 'phone' => '81911112222']],
                ['label' => '2º lugar', 'name' => 'Cafeteira', 'winner' => null],
            ]));
    }

    public function testAClosedRaffleWithoutExtraPrizesGivesAnEmptyList(): void
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->closed(3)->for($member->company)->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 10]);

        $this->actingAs($member->user)
            ->get(route('company.raffles.sales', [$member->company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('result.extra_prizes', []));
    }

    public function testHasNoResultWhileTheRaffleIsOnSale(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('result', null)->where('raffle.is_on_sale', true));
    }

    public function testOffersTheCancellationOnlyWhileTheRaffleIsOnSale(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();

        $this->actingAs($user)
            ->get(route('company.raffles.sales', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.can_cancel', true)->where('raffle.is_cancelled', false));
    }

    public function testShowsACancelledRaffleWithItsDateAndStillListsWhoPaidToGiveTheMoneyBack(): void
    {
        $member = CompanyMember::factory()->owner()->create();
        $raffle = Raffle::factory()->cancelled()->for($member->company)->create(['cancelled_at' => '2027-01-20 15:00:00']);
        Purchase::factory()->paid()->for($raffle)->create(['buyer_name' => 'Maria Silva', 'buyer_email' => 'maria@example.com']);

        $this->actingAs($member->user)
            ->get(route('company.raffles.sales', [$member->company, $raffle, 'status' => 'paid']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffle.is_cancelled', true)
                ->where('raffle.cancelled_at', '2027-01-20')
                ->where('raffle.can_cancel', false)
                ->has('purchases', 1)
                ->where('purchases.0.buyer_email', 'maria@example.com'));
    }
}
