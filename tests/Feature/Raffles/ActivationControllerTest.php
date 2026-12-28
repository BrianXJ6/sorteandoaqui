<?php

namespace Tests\Feature\Raffles;

use App\Enums\Payments\ActivationChargeStatus;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Models\ActivationCharge;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ActivationControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.mercadopago.base_url' => 'https://gateway.test', 'services.mercadopago.access_token' => 'TEST-token']);
    }

    /**
     * Make the gateway answer for the creation of a PIX and for the check of the payment with the given status.
     */
    private function gateway(string $status = 'pending'): void
    {
        Http::fake([
            'gateway.test/v1/payments' => fn (Request $request) => Http::response([
                'id' => 777001,
                'status' => 'pending',
                'transaction_amount' => $request['transaction_amount'],
                'external_reference' => $request['external_reference'],
                'date_of_expiration' => $request['date_of_expiration'],
                'point_of_interaction' => ['transaction_data' => ['qr_code' => '00020126pixcode', 'ticket_url' => 'https://www.mercadopago.com.br/payments/777001/ticket']],
            ], 201),
            'gateway.test/v1/payments/777001' => function () use ($status) {
                $charge = ActivationCharge::query()->where('gateway_payment_id', '777001')->firstOrFail();

                return Http::response([
                    'id' => 777001,
                    'status' => $status,
                    'transaction_amount' => $charge->amount_cents / 100,
                    'external_reference' => $charge->reference,
                ]);
            },
        ]);
    }

    public function testAsksForThePixAndOpensThePaymentScreen(): void
    {
        $this->gateway();
        [$user, $company, $raffle] = $this->paidDraft();

        $this->actingAs($user)
            ->post(route('company.raffles.activation.store', [$company, $raffle]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('company.raffles.activation.show', [$company, $raffle]));

        $charge = $raffle->activationCharges()->sole();
        $this->assertSame(10_000, $charge->amount_cents);
        Http::assertSent(fn (Request $request): bool => $request['payer'] === ['email' => $user->email]);
    }

    public function testTheScreenShowsThePixThatCanBePaid(): void
    {
        $this->gateway();
        [$user, $company, $raffle] = $this->paidDraft();
        $this->actingAs($user)->post(route('company.raffles.activation.store', [$company, $raffle]));

        $this->actingAs($user)
            ->get(route('company.raffles.activation.show', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('raffles/activation')
                ->where('fee', '100,00')
                ->where('paid', false)
                ->where('raffle.prize_name', $raffle->prize_name)
                ->where('charge.amount', '100,00')
                ->where('charge.is_payable', true)
                ->where('charge.qr_code', '00020126pixcode')
                ->has('charge.qr_svg'));
    }

    public function testTheScreenOffersToAskForThePixWhenThereIsNoneToPay(): void
    {
        [$user, $company, $raffle] = $this->paidDraft();
        ActivationCharge::factory()->expired()->for($raffle)->create();

        $this->actingAs($user)
            ->get(route('company.raffles.activation.show', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->component('raffles/activation')->where('charge', null)->where('fee', '100,00'));
    }

    public function testTheScreenDoesNotShowAPixThatWentPastItsTimeEvenIfNothingClosedItYet(): void
    {
        [$user, $company, $raffle] = $this->paidDraft();
        ActivationCharge::factory()->for($raffle)->create(['expires_at' => Carbon::now()->subMinute()]);

        $this->actingAs($user)
            ->get(route('company.raffles.activation.show', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('charge', null));
    }

    public function testCheckingThePaymentOnlyAsksAboutTheChargesThatAreStillPending(): void
    {
        Http::fake();
        [$user, $company, $raffle] = $this->paidDraft();
        ActivationCharge::factory()->expired()->for($raffle)->create();
        ActivationCharge::factory()->cancelled()->for($raffle)->create();
        ActivationCharge::factory()->for($raffle)->create(['gateway_payment_id' => null]);

        $this->actingAs($user)->post(route('company.raffles.activation.verify', [$company, $raffle]))->assertSessionHasNoErrors();

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'gateway.test'));
    }

    public function testCheckingThePaymentIsLimitedByTheRateLimiter(): void
    {
        $this->assertContains('throttle:12,1', app('router')->getRoutes()->getByName('company.raffles.activation.verify')->gatherMiddleware());
    }

    public function testTheScreenNeverExposesTheIdOfThePaymentInTheGateway(): void
    {
        [$user, $company, $raffle] = $this->paidDraft();
        $charge = ActivationCharge::factory()->for($raffle)->create(['gateway_payment_id' => '555123456']);

        $response = $this->actingAs($user)->get(route('company.raffles.activation.show', [$company, $raffle]));

        $this->assertStringNotContainsString('555123456', $response->getContent());
        $this->assertNotNull($charge->id);
    }

    public function testSaysThatTheFeeWasPaidWhenTheRaffleCouldNotBePublished(): void
    {
        [$user, $company, $raffle] = $this->paidDraft();
        ActivationCharge::factory()->paid()->for($raffle)->create(['amount_cents' => 10_000]);

        $this->actingAs($user)
            ->get(route('company.raffles.activation.show', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('paid', true)->where('charge', null));
    }

    public function testAPublishedRaffleGoesBackToItsOwnScreen(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $raffle = Raffle::factory()->active()->for($company)->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);

        $this->actingAs($user)
            ->get(route('company.raffles.activation.show', [$company, $raffle]))
            ->assertRedirect(route('company.raffles.show', [$company, $raffle]));
    }

    public function testCheckingThePaymentNowPublishesTheRaffleWhenItWasPaid(): void
    {
        $this->gateway('approved');
        [$user, $company, $raffle] = $this->paidDraft();
        $this->actingAs($user)->post(route('company.raffles.activation.store', [$company, $raffle]));

        $this->actingAs($user)
            ->post(route('company.raffles.activation.verify', [$company, $raffle]))
            ->assertRedirect(route('company.raffles.activation.show', [$company, $raffle]));

        $this->assertSame(ActivationChargeStatus::Paid, $raffle->activationCharges()->sole()->status);
        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
        $this->actingAs($user)
            ->get(route('company.raffles.activation.show', [$company, $raffle]))
            ->assertRedirect(route('company.raffles.show', [$company, $raffle]));
    }

    public function testCheckingThePaymentWhileItIsNotPaidChangesNothing(): void
    {
        $this->gateway('pending');
        [$user, $company, $raffle] = $this->paidDraft();
        $this->actingAs($user)->post(route('company.raffles.activation.store', [$company, $raffle]));

        $this->actingAs($user)->post(route('company.raffles.activation.verify', [$company, $raffle]))->assertSessionHasNoErrors();

        $this->assertSame(RaffleStatus::Draft, $raffle->fresh()->status);
        $this->assertSame(ActivationChargeStatus::Pending, $raffle->activationCharges()->sole()->status);
    }

    public function testShowsAnErrorWhenTheGatewayIsDown(): void
    {
        Http::fake(['gateway.test/*' => Http::response('', 503)]);
        [$user, $company, $raffle] = $this->paidDraft();

        $this->actingAs($user)
            ->post(route('company.raffles.activation.store', [$company, $raffle]))
            ->assertSessionHasErrors(['payment' => 'Não foi possível falar com o serviço de pagamento agora. Tente de novo em instantes.']);

        $this->assertSame(0, ActivationCharge::query()->count());
    }

    public function testAFreeRaffleCannotAskForAPix(): void
    {
        Http::fake();
        [$user, $company] = $this->memberWithCompany();
        ReceivingAccount::factory()->for($company)->default()->create();
        $raffle = Raffle::factory()->for($company)->create();

        $this->actingAs($user)
            ->post(route('company.raffles.activation.store', [$company, $raffle]))
            ->assertSessionHasErrors('raffle');

        Http::assertNothingSent();
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $raffle = Raffle::factory()->create();

        $this->get(route('company.raffles.activation.show', [$raffle->company, $raffle]))->assertRedirect(route('login'));
        $this->post(route('company.raffles.activation.store', [$raffle->company, $raffle]))->assertRedirect(route('login'));
        $this->post(route('company.raffles.activation.verify', [$raffle->company, $raffle]))->assertRedirect(route('login'));
    }

    public function testHidesTheRaffleFromAUserWhoDoesNotBelongToTheCompany(): void
    {
        Http::fake();
        [, $company, $raffle] = $this->paidDraft();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get(route('company.raffles.activation.show', [$company, $raffle]))->assertNotFound();
        $this->actingAs($stranger)->post(route('company.raffles.activation.store', [$company, $raffle]))->assertNotFound();
        $this->actingAs($stranger)->post(route('company.raffles.activation.verify', [$company, $raffle]))->assertNotFound();

        Http::assertNothingSent();
    }

    public function testDoesNotReachTheRaffleOfAnotherCompany(): void
    {
        [$user, $company] = $this->memberWithCompany();
        $foreign = Raffle::factory()->create();

        $this->actingAs($user)->get(route('company.raffles.activation.show', [$company, $foreign]))->assertNotFound();
    }

    public function testASuspendedCompanyCannotStartAPayment(): void
    {
        Http::fake();
        $member = CompanyMember::factory()->for(Company::factory()->suspended())->create();
        ReceivingAccount::factory()->for($member->company)->default()->create();
        $raffle = Raffle::factory()->for($member->company)->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);

        $this->actingAs($member->user)->post(route('company.raffles.activation.store', [$member->company, $raffle]))->assertForbidden();

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'gateway.test'));
    }

    /**
     * Create a collaborator of a new company, who can manage its raffles like an owner.
     *
     * @return array{User, Company}
     */
    private function memberWithCompany(): array
    {
        $member = CompanyMember::factory()->create();

        return [$member->user, $member->company];
    }

    /**
     * Create a draft of the Basic tier, with a receiving account, whose fee is R$ 100.
     *
     * @return array{User, Company, Raffle}
     */
    private function paidDraft(): array
    {
        [$user, $company] = $this->memberWithCompany();
        ReceivingAccount::factory()->for($company)->default()->create();
        $raffle = Raffle::factory()->for($company)->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);

        return [$user, $company, $raffle];
    }
}
