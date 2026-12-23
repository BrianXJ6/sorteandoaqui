<?php

namespace Tests\Feature\Support;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleTier;
use App\Enums\Users\InternalRole;
use App\Models\CompanyMember;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use OwenIt\Auditing\Models\Audit;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CorrectRaffleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{InternalRole}>
     */
    public static function whoWorksInTheSupport(): array
    {
        return [
            'support' => [InternalRole::Support],
            'admin' => [InternalRole::Admin],
        ];
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'missing prize' => [['prize_name' => ''], 'prize_name'],
            'prize that is too long' => [['prize_name' => 'x'], 'prize_name'],
            'missing quantity' => [['total_numbers' => ''], 'total_numbers'],
            'quantity that is not a number' => [['total_numbers' => 'dez'], 'total_numbers'],
            'quantity below the minimum' => [['total_numbers' => '1'], 'total_numbers'],
            'quantity above the maximum' => [['total_numbers' => '100001'], 'total_numbers'],
            'missing price' => [['number_price' => ''], 'number_price'],
            'price that is not money' => [['number_price' => 'cinco'], 'number_price'],
            'price with three decimals' => [['number_price' => '5,123'], 'number_price'],
            'price below the minimum' => [['number_price' => '0'], 'number_price'],
            'price above the maximum' => [['number_price' => '10000,01'], 'number_price'],
            'missing reason' => [['reason' => ''], 'reason'],
            'reason that is too long' => [['reason' => 'x'], 'reason'],
        ];
    }

    #[DataProvider('whoWorksInTheSupport')]
    public function testTheSupportAndTheAdminCorrectTheLockedFieldsAndGoBackToTheList(InternalRole $role): void
    {
        config(['audit.console' => true]);
        $user = User::factory()->internal($role)->create();
        $raffle = $this->freeRaffle();

        $this->actingAs($user)
            ->patch(route('support.raffles.correction.update', $raffle), $this->payload(['prize_name' => 'Cesta de café', 'number_price' => '5,5']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('support.raffles.index'));

        $fresh = $raffle->fresh();
        $this->assertSame('Cesta de café', $fresh->prize_name);
        $this->assertSame(550, $fresh->number_price_cents);
        $audit = Audit::query()->where('auditable_id', $raffle->id)->sole();
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('Erro de digitação ao publicar.', $audit->new_values['reason']);
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputAndChangesNothing(array $override, string $field): void
    {
        config(['audit.console' => true]);
        $raffle = $this->freeRaffle();
        $override = match (true) {
            ($override['prize_name'] ?? null) === 'x' => ['prize_name' => str_repeat('x', Raffle::PRIZE_NAME_MAX_LENGTH + 1)],
            ($override['reason'] ?? null) === 'x' => ['reason' => str_repeat('x', Raffle::CORRECTION_REASON_MAX_LENGTH + 1)],
            default => $override,
        };

        $this->actingAs(User::factory()->internal()->create())
            ->patch(route('support.raffles.correction.update', $raffle), $this->payload($override))
            ->assertSessionHasErrors($field);

        $this->assertSame('Cesta de cafe', $raffle->fresh()->prize_name);
        $this->assertSame(0, Audit::query()->count());
    }

    public function testExplainsOnTheQuantityThatTheCorrectionWouldMoveTheTier(): void
    {
        $raffle = $this->freeRaffle();

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->patch(route('support.raffles.correction.update', $raffle), $this->payload(['total_numbers' => '11']))
            ->assertSessionHasErrors(['total_numbers' => 'Esta correção mudaria a faixa ou a modalidade do sorteio, o que só o organizador pode fazer antes de publicar. Mantenha a quantidade e o valor na mesma faixa.']);

        $this->assertSame(10, $raffle->fresh()->total_numbers);
    }

    public function testExplainsOnTheQuantityThatItCannotBeBelowWhatIsInUse(): void
    {
        $raffle = $this->freeRaffle();
        $purchase = Purchase::factory()->paid()->for($raffle)->create(['quantity' => 1]);
        Ticket::factory()->for($purchase)->create(['number' => 7]);

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->patch(route('support.raffles.correction.update', $raffle), $this->payload(['total_numbers' => '5']))
            ->assertSessionHasErrors(['total_numbers' => 'A quantidade não pode ficar abaixo de 8, porque já há números reservados ou vendidos até aí.']);
    }

    public function testExplainsThatADraftCannotBeCorrectedByTheSupport(): void
    {
        $draft = Raffle::factory()->create(['prize_name' => 'Cesta']);

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->patch(route('support.raffles.correction.update', $draft), $this->payload())
            ->assertSessionHasErrors('raffle');

        $this->assertSame('Cesta', $draft->fresh()->prize_name);
    }

    public function testNobodyElseCanCorrectIt(): void
    {
        $raffle = $this->freeRaffle();
        $owner = CompanyMember::factory()->owner()->for($raffle->company)->create()->user;
        $users = [
            'owner of the raffle' => $owner,
            'seller' => User::factory()->internal(InternalRole::Seller)->create(),
            'a user with no role' => User::factory()->create(),
        ];

        foreach ($users as $who => $user) {
            $this->actingAs($user)
                ->patch(route('support.raffles.correction.update', $raffle), $this->payload(['prize_name' => 'Trocado']))
                ->assertNotFound();
            $this->actingAs($user)->get(route('support.raffles.correction.edit', $raffle))->assertNotFound();

            $this->assertSame('Cesta de cafe', $raffle->fresh()->prize_name, "Changed by {$who}.");
        }
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $raffle = $this->freeRaffle();

        $this->patch(route('support.raffles.correction.update', $raffle), $this->payload())->assertRedirect(route('login'));
        $this->get(route('support.raffles.correction.edit', $raffle))->assertRedirect(route('login'));
    }

    public function testAnUnknownRaffleIsNotFound(): void
    {
        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get('/suporte/sorteios/999999/corrigir')
            ->assertNotFound();
    }

    public function testTheFormShowsTheCurrentValuesAndWhoCorrectedItBefore(): void
    {
        config(['audit.console' => true]);
        $support = User::factory()->internal(InternalRole::Support)->create(['name' => 'Carla do Suporte']);
        $raffle = $this->freeRaffle(['number_price_cents' => 550]);
        $this->actingAs($support)->patch(route('support.raffles.correction.update', $raffle), $this->payload(['prize_name' => 'Cesta de café', 'number_price' => '5,50']));

        $this->actingAs($support)
            ->get(route('support.raffles.correction.edit', $raffle))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('support/raffle-correction')
                ->where('raffle.prize_name', 'Cesta de café')
                ->where('raffle.number_price_input', '5,50')
                ->where('raffle.can_correct', true)
                ->has('corrections', 1)
                ->where('corrections.0.who', 'Carla do Suporte')
                ->where('corrections.0.reason', 'Erro de digitação ao publicar.')
                ->where('corrections.0.before.prize_name', 'Cesta de cafe')
                ->where('corrections.0.after.prize_name', 'Cesta de café'));
    }

    public function testTheFormOfADraftTellsThatItCannotBeCorrected(): void
    {
        $draft = Raffle::factory()->create();

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get(route('support.raffles.correction.edit', $draft))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('raffle.can_correct', false));
    }

    public function testThePublicPageShowsTheCorrectedPrizeAtTheSameAddress(): void
    {
        $raffle = $this->freeRaffle(['slug' => 'cesta-de-cafe-abc123']);

        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->patch(route('support.raffles.correction.update', $raffle), $this->payload(['prize_name' => 'Cesta de café']));

        $this->get('/sorteio/cesta-de-cafe-abc123')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('raffle.prize_name', 'Cesta de café'));
    }

    /**
     * Create a raffle on sale of the free tier, with 10 fixed numbers of R$ 5,00.
     *
     * @param array<string, mixed> $attributes
     */
    private function freeRaffle(array $attributes = []): Raffle
    {
        return Raffle::factory()->active()->create([
            'prize_name' => 'Cesta de cafe',
            'modality' => RaffleModality::FixedNumbers,
            'total_numbers' => 10,
            'number_price_cents' => 500,
            'tier' => RaffleTier::Free,
            'max_simultaneous_reservations' => 10,
            ...$attributes,
        ]);
    }

    /**
     * The input of a correction that changes nothing wrong, with what each test overrides.
     *
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return [
            'prize_name' => 'Cesta de cafe',
            'total_numbers' => '10',
            'number_price' => '5,00',
            'reason' => 'Erro de digitação ao publicar.',
            ...$override,
        ];
    }
}
