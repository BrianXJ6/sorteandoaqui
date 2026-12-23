<?php

namespace Tests\Feature\Raffles;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReservationControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'missing name' => [['buyer_name' => ''], 'buyer_name'],
            'name too long' => [['buyer_name' => str_repeat('a', 101)], 'buyer_name'],
            'missing e-mail' => [['buyer_email' => ''], 'buyer_email'],
            'e-mail that is not one' => [['buyer_email' => 'maria'], 'buyer_email'],
            'phone with too few digits' => [['buyer_phone' => '(81) 9999'], 'buyer_phone'],
            'phone with too many digits' => [['buyer_phone' => '55819999999999999'], 'buyer_phone'],
            'numbers that are not numbers' => [['numbers' => ['abc']], 'numbers.0'],
            'a negative number' => [['numbers' => [-1]], 'numbers.0'],
            'numbers that are not a list' => [['numbers' => 'abc'], 'numbers'],
            'more numbers than a grid has' => [['numbers' => range(0, 100)], 'numbers'],
        ];
    }

    public function testReservesFixedNumbersForAVisitorAndTakesThemToThePurchase(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers);

        $response = $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [2, 5]]));

        $purchase = Purchase::query()->firstOrFail();
        $response->assertSessionHasNoErrors()->assertRedirect(route('purchases.show', $purchase->token));
        $this->assertSame(PurchaseStatus::Reserved, $purchase->status);
        $this->assertSame(2, $purchase->quantity);
        $this->assertSame(1_000, $purchase->amount_cents);
        $this->assertSame([2, 5], $purchase->tickets()->orderBy('number')->pluck('number')->all());
        $this->assertTrue($purchase->raffle->is($raffle));
    }

    public function testKeepsTheBuyerEmailAndPhoneInTheFormatThatTheLimitCompares(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers);

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload([
            'numbers' => [1],
            'buyer_email' => '  Maria.Silva@Example.COM ',
            'buyer_phone' => '(81) 99999-9999',
        ]));

        $purchase = Purchase::query()->firstOrFail();
        $this->assertSame('maria.silva@example.com', $purchase->buyer_email);
        $this->assertSame('81999999999', $purchase->buyer_phone);
    }

    public function testReservesAQuantityOfQuotasWithoutChoosingNumbers(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas, total: 100);

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['quantity' => '10']))
            ->assertSessionHasNoErrors();

        $purchase = Purchase::query()->firstOrFail();
        $this->assertSame(10, $purchase->quantity);
        $this->assertSame(0, $purchase->tickets()->count());
    }

    public function testWorksWithoutAPhone(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers);

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [1], 'buyer_phone' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull(Purchase::query()->firstOrFail()->buyer_phone);
    }

    public function testAlsoWorksForASignedInUser(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers);

        $this->actingAs(User::factory()->create())
            ->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [1]]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Purchase::query()->count());
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputAndReservesNothing(array $overrides, string $field): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers);

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [1], ...$overrides]))
            ->assertSessionHasErrors($field);

        $this->assertSame(0, Purchase::query()->count());
    }

    public function testRejectsAQuantityThatIsNotAPositiveNumber(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas, total: 100);

        foreach (['0', '-3', 'dez', '1.5', '100001'] as $quantity) {
            $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['quantity' => $quantity]))
                ->assertSessionHasErrors('quantity');
        }

        $this->assertSame(0, Purchase::query()->count());
    }

    public function testAsksForTheNumbersWhenTheRaffleIsOfFixedNumbers(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers);

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['quantity' => '3']))
            ->assertSessionHasErrors(['numbers' => 'Este sorteio é de números fixos: escolha os números que deseja.']);
    }

    public function testAsksForTheQuantityWhenTheRaffleIsOfQuotas(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas, total: 100);

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [1, 2]]))
            ->assertSessionHasErrors(['numbers' => 'Este sorteio é de cotas aleatórias: informe a quantidade de cotas.']);
    }

    public function testTellsWhichNumbersWereTakenByAnotherBuyer(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers, total: 100);
        Ticket::factory()->for(Purchase::factory()->paid()->for($raffle)->create())->create(['number' => 7]);

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [7, 8]]))
            ->assertSessionHasErrors(['numbers' => 'O número 07 não está mais disponível. Escolha outro.']);

        $this->assertSame(1, Purchase::query()->count());
    }

    public function testTellsTheBuyerTheyReachedTheLimitOfReservations(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers, limit: 2);
        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [1, 2]]));

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [3]]))
            ->assertSessionHasErrors('reservation');

        $this->assertSame(1, Purchase::query()->count());
    }

    public function testTellsHowManyQuotasAreLeft(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas, total: 5, limit: 5);
        Purchase::factory()->for($raffle)->create(['quantity' => 4, 'buyer_email' => 'joao@example.com']);

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['quantity' => '3']))
            ->assertSessionHasErrors(['quantity' => 'Só resta 1 cota disponível.']);
    }

    public function testDoesNotExistForTheVisitorWhileTheRaffleIsADraft(): void
    {
        $draft = Raffle::factory()->create();

        $this->post(route('raffles.reservations.store', $draft->slug), $this->payload(['numbers' => [1]]))->assertNotFound();

        $this->assertSame(0, Purchase::query()->count());
    }

    public function testAnUnknownAddressOrTheNumericIdIsNotFound(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers);

        $this->post('/sorteio/nao-existe-abc123/reservas', $this->payload(['numbers' => [1]]))->assertNotFound();
        $this->post('/sorteio/'.$raffle->id.'/reservas', $this->payload(['numbers' => [1]]))->assertNotFound();
    }

    public function testStopsWhoTriesToReserveMoreThanTenTimesInAMinute(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers, total: 100, limit: 100);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [$attempt]]))
                ->assertSessionHasNoErrors();
        }

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [50]]))
            ->assertTooManyRequests();

        $this->assertSame(10, Purchase::query()->count());
    }

    /**
     * Create a raffle on sale.
     */
    private function raffle(RaffleModality $modality, int $total = 10, int $limit = 10): Raffle
    {
        return Raffle::factory()->active()->create([
            'modality' => $modality,
            'total_numbers' => $total,
            'number_price_cents' => 500,
            'max_simultaneous_reservations' => $limit,
        ]);
    }

    /**
     * Build what the form sends, overriding only what the test cares about.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'buyer_name' => 'Maria Silva',
            'buyer_email' => 'maria@example.com',
            ...$overrides,
        ];
    }

    public function testRefusesToReserveInARaffleThatWasClosedWhileThePageWasOpen(): void
    {
        $raffle = Raffle::factory()->closed()->create(['modality' => RaffleModality::FixedNumbers]);
        $before = Purchase::query()->count();

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [1]]))
            ->assertSessionHasErrors(['raffle' => 'Este sorteio não está no ar.']);

        $this->assertSame($before, Purchase::query()->count());
    }

    public function testExplainsThatTheRaffleIsNotOnSaleWhileTheAccountIsSuspended(): void
    {
        $raffle = Raffle::factory()->active()->for(Company::factory()->suspended())->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 10]);

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [1]]))
            ->assertSessionHasErrors(['raffle' => 'Este sorteio não está no ar.']);

        $this->assertSame(0, Purchase::query()->count());
    }

    public function testExplainsThatTheRaffleIsNotOnSaleOnceItWasCancelled(): void
    {
        $raffle = Raffle::factory()->cancelled()->create(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 10]);

        $this->post(route('raffles.reservations.store', $raffle->slug), $this->payload(['numbers' => [1]]))
            ->assertSessionHasErrors(['raffle' => 'Este sorteio não está no ar.']);

        $this->assertSame(0, Purchase::query()->count());
    }
}
