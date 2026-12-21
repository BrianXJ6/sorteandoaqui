<?php

namespace Tests\Feature\Tickets;

use App\Models\Purchase;
use App\Notifications\Tickets\PurchaseLinksRecovered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PurchaseRecoveryControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testShowsTheFormToAnyone(): void
    {
        $this->get(route('purchases.recover'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('purchases/recover'));
    }

    public function testSendsTheLinksToTheAddressThatHasPurchases(): void
    {
        Notification::fake();
        Purchase::factory()->create(['buyer_email' => 'maria@example.com']);

        $this->from('/recuperar-bilhetes')
            ->post(route('purchases.recover.send'), ['email' => 'maria@example.com'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/recuperar-bilhetes');

        Notification::assertSentOnDemandTimes(PurchaseLinksRecovered::class, 1);
    }

    public function testAnswersExactlyTheSameWhetherOrNotTheAddressHasPurchases(): void
    {
        Notification::fake();
        Purchase::factory()->create(['buyer_email' => 'maria@example.com']);

        $withPurchases = $this->from('/recuperar-bilhetes')->post(route('purchases.recover.send'), ['email' => 'maria@example.com']);
        $withoutPurchases = $this->from('/recuperar-bilhetes')->post(route('purchases.recover.send'), ['email' => 'ninguem@example.com']);

        $this->assertSame($withPurchases->getStatusCode(), $withoutPurchases->getStatusCode());
        $this->assertSame($withPurchases->getTargetUrl(), $withoutPurchases->getTargetUrl());
        $withPurchases->assertSessionHasNoErrors();
        $withoutPurchases->assertSessionHasNoErrors();
        Notification::assertSentOnDemandTimes(PurchaseLinksRecovered::class, 1);
    }

    public function testNeverReturnsTheDataOfAPurchaseOnTheScreen(): void
    {
        Notification::fake();
        $purchase = Purchase::factory()->create(['buyer_email' => 'maria@example.com', 'buyer_name' => 'Maria Silva']);

        $response = $this->followingRedirects()->from('/recuperar-bilhetes')
            ->post(route('purchases.recover.send'), ['email' => 'maria@example.com']);

        foreach ([$purchase->token, 'Maria Silva', (string) $purchase->raffle->prize_name] as $private) {
            $response->assertDontSee($private, false);
        }
    }

    public function testRejectsAnAddressThatIsNotAnEmail(): void
    {
        Notification::fake();

        $this->post(route('purchases.recover.send'), ['email' => 'maria'])->assertSessionHasErrors('email');
        $this->post(route('purchases.recover.send'), ['email' => ''])->assertSessionHasErrors('email');

        Notification::assertNothingSent();
    }

    public function testLimitsHowOftenTheSameAddressCanBeAskedForWhetherOrNotItHasPurchases(): void
    {
        Notification::fake();
        Purchase::factory()->create(['buyer_email' => 'maria@example.com']);

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->post(route('purchases.recover.send'), ['email' => 'maria@example.com'])->assertSessionHasNoErrors();
        }

        $this->post(route('purchases.recover.send'), ['email' => 'Maria@Example.com'])->assertTooManyRequests();
        $this->post(route('purchases.recover.send'), ['email' => 'ninguem@example.com'])->assertSessionHasNoErrors();
    }

    public function testStopsWhoTriesManyAddressesInAMinute(): void
    {
        Notification::fake();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('purchases.recover.send'), ['email' => "pessoa{$attempt}@example.com"])->assertSessionHasNoErrors();
        }

        $this->post(route('purchases.recover.send'), ['email' => 'outra@example.com'])->assertTooManyRequests();
    }
}
