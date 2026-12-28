<?php

namespace Tests\Feature\Raffles;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\RafflePrize;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Raffles\ExtraPrizesWon;
use App\Notifications\Raffles\RaffleWon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegisterRaffleResultControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'missing number' => [['winning_number' => ''], 'winning_number'],
            'number that is not a number' => [['winning_number' => 'sete'], 'winning_number'],
            'number with decimals' => [['winning_number' => '3.5'], 'winning_number'],
            'negative number' => [['winning_number' => '-1'], 'winning_number'],
            'number above any raffle' => [['winning_number' => '100000'], 'winning_number'],
            'note that is too long' => [['draw_note' => str_repeat('a', 501)], 'draw_note'],
        ];
    }

    public function testRegistersTheResultAndGoesBackToTheSales(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $winner = $this->paidNumber($raffle, 4);

        $this->actingAs($user)
            ->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '4', 'draw_note' => '  Loteria Federal  '])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('company.raffles.sales', [$company, $raffle]));

        $fresh = $raffle->fresh();
        $this->assertSame(RaffleStatus::Closed, $fresh->status);
        $this->assertSame(4, $fresh->winning_number);
        $this->assertSame($winner->id, $fresh->winner_purchase_id);
        $this->assertSame('Loteria Federal', $fresh->draw_note);
        Notification::assertSentOnDemandTimes(RaffleWon::class, 1);
    }

    public function testClosingTheRaffleAlsoAwardsAndAnnouncesTheExtraPrizes(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $bonus = RafflePrize::factory()->for($raffle)->bonus(6)->create(['name' => 'Vale-compras']);
        $ranking = RafflePrize::factory()->for($raffle)->ranking(1)->create(['name' => 'Churrasqueira']);
        $this->paidNumber($raffle, 4);
        $holder = $this->paidNumber($raffle, 6);
        $unpaid = Purchase::factory()->for($raffle)->create(['quantity' => 5]);
        foreach ([0, 1, 2, 3, 5] as $number) {
            Ticket::factory()->for($unpaid)->create(['number' => $number]);
        }

        $this->actingAs($user)->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '4'])->assertSessionHasNoErrors();

        $this->assertSame($holder->id, $bonus->fresh()->winner_purchase_id);
        $this->assertNotNull($ranking->fresh()->winner_purchase_id);
        $this->assertNotSame($unpaid->id, $ranking->fresh()->winner_purchase_id);
        Notification::assertSentOnDemandTimes(RaffleWon::class, 1);
        Notification::assertSentOnDemandTimes(ExtraPrizesWon::class, 2);
    }

    public function testARefusedResultAwardsNothing(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $bonus = RafflePrize::factory()->for($raffle)->bonus(6)->create();
        $this->paidNumber($raffle, 6);

        $this->actingAs($user)->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '9'])->assertSessionHasErrors('winning_number');

        $this->assertNull($bonus->fresh()->winner_purchase_id);
        Notification::assertNothingSent();
    }

    public function testTheNoteIsOptional(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $this->paidNumber($raffle, 4);

        $this->actingAs($user)
            ->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '4'])
            ->assertSessionHasNoErrors();

        $this->assertNull($raffle->fresh()->draw_note);
    }

    public function testAllowsACollaboratorToo(): void
    {
        Notification::fake();
        $company = Company::factory()->create();
        $collaborator = CompanyMember::factory()->for($company)->create()->user;
        $raffle = Raffle::factory()->active()->for($company)->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 10]);
        $this->paidNumber($raffle, 2);

        $this->actingAs($collaborator)
            ->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '2'])
            ->assertSessionHasNoErrors();

        $this->assertSame(RaffleStatus::Closed, $raffle->fresh()->status);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputAndClosesNothing(array $overrides, string $field): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();
        $this->paidNumber($raffle, 4);

        $this->actingAs($user)
            ->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '4', ...$overrides])
            ->assertSessionHasErrors($field);

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testExplainsThatANumberNobodyBoughtCannotWinAndClosesNothing(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();

        $this->actingAs($user)
            ->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '5'])
            ->assertSessionHasErrors(['winning_number' => 'O número 5 não foi vendido. O sorteio é externo: se ele tem uma regra para número não vendido, como "vale o próximo", aplique-a por fora e informe o número vencedor.']);

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testExplainsThatANumberWhosePaymentWasNotConfirmedCannotWinYet(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();
        $purchase = Purchase::factory()->underReview()->for($raffle)->create(['quantity' => 1]);
        Ticket::factory()->for($purchase)->create(['number' => 5]);

        $this->actingAs($user)
            ->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '5'])
            ->assertSessionHasErrors(['winning_number' => 'O número 5 está reservado, mas o pagamento ainda não foi confirmado. Dê baixa nas vendas e registre o resultado de novo.']);

        $this->assertSame(PurchaseStatus::UnderReview, $purchase->fresh()->status);
    }

    public function testTellsTheValidRangeWhenTheNumberDoesNotExistInThisRaffle(): void
    {
        [$user, $company, $raffle] = $this->setUpRaffle();

        $this->actingAs($user)
            ->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '10'])
            ->assertSessionHasErrors(['winning_number' => 'O número 10 não existe neste sorteio. Os números vão de 0 a 9.']);
    }

    public function testDoesNotAllowTheResultToBeChangedAfterItWasRegistered(): void
    {
        Notification::fake();
        [$user, $company, $raffle] = $this->setUpRaffle();
        $this->paidNumber($raffle, 4);
        $this->paidNumber($raffle, 6);
        $this->actingAs($user)->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '4']);

        $this->actingAs($user)
            ->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '6'])
            ->assertSessionHasErrors(['winning_number' => 'O resultado deste sorteio já foi registrado e não pode mais ser alterado.']);

        $this->assertSame(4, $raffle->fresh()->winning_number);
        Notification::assertSentOnDemandTimes(RaffleWon::class, 1);
    }

    public function testExplainsThatADraftHasNoResultToRegister(): void
    {
        $member = CompanyMember::factory()->create();
        $draft = Raffle::factory()->for($member->company)->create();

        $this->actingAs($member->user)
            ->post(route('company.raffles.result', [$member->company, $draft]), ['winning_number' => '1'])
            ->assertSessionHasErrors(['raffle' => 'Este sorteio não está no ar.']);
    }

    public function testSendsAGuestToTheLogin(): void
    {
        [, $company, $raffle] = $this->setUpRaffle();
        $this->paidNumber($raffle, 4);

        $this->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '4'])->assertRedirect(route('login'));

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testHidesTheCompanyFromAUserWhoDoesNotBelongToIt(): void
    {
        [, $company, $raffle] = $this->setUpRaffle();
        $this->paidNumber($raffle, 4);

        $this->actingAs(User::factory()->create())
            ->post(route('company.raffles.result', [$company, $raffle]), ['winning_number' => '4'])
            ->assertNotFound();

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testDoesNotReachARaffleOfAnotherCompany(): void
    {
        [$user, $company] = $this->setUpRaffle();
        $foreign = Raffle::factory()->active()->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 10]);
        $this->paidNumber($foreign, 4);

        $this->actingAs($user)
            ->post(route('company.raffles.result', [$company, $foreign]), ['winning_number' => '4'])
            ->assertNotFound();

        $this->assertSame(RaffleStatus::Active, $foreign->fresh()->status);
    }

    /**
     * Make a purchase that is paid hold a number of the raffle.
     */
    private function paidNumber(Raffle $raffle, int $number): Purchase
    {
        $purchase = Purchase::factory()->paid()->for($raffle)->create(['quantity' => 1]);
        Ticket::factory()->for($purchase)->create(['number' => $number]);

        return $purchase;
    }

    /**
     * Create a member of a company with a raffle on sale of 10 fixed numbers.
     *
     * @return array{User, Company, Raffle}
     */
    private function setUpRaffle(): array
    {
        $member = CompanyMember::factory()->create();
        $raffle = Raffle::factory()->active()->for($member->company)->create([
            'modality' => RaffleModality::FixedNumbers,
            'total_numbers' => 10,
            'max_simultaneous_reservations' => 10,
        ]);

        return [$member->user, $member->company, $raffle];
    }
}
