<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\SendPurchaseLinksAction;
use App\Models\Purchase;
use App\Notifications\Tickets\PurchaseLinksRecovered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendPurchaseLinksActionTest extends TestCase
{
    use RefreshDatabase;

    public function testSendsOneEmailWithTheLinksOfThePurchasesOfThatAddress(): void
    {
        Notification::fake();
        $buyer = ['buyer_email' => 'maria@example.com', 'buyer_name' => 'Maria Silva'];
        $reserved = Purchase::factory()->create($buyer);
        $review = Purchase::factory()->underReview()->create($buyer);
        $paid = Purchase::factory()->paid()->create($buyer);

        $this->send('maria@example.com');

        Notification::assertSentOnDemandTimes(PurchaseLinksRecovered::class, 1);
        Notification::assertSentOnDemand(
            PurchaseLinksRecovered::class,
            fn (PurchaseLinksRecovered $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === ['maria@example.com' => 'Maria Silva']
                && $notification->purchases->pluck('id')->sort()->values()->all() === collect([$reserved->id, $review->id, $paid->id])->sort()->values()->all(),
        );
    }

    public function testFindsThePurchasesWhateverTheCaseAndSpacesOfTheAddressTyped(): void
    {
        Notification::fake();
        Purchase::factory()->create(['buyer_email' => 'maria@example.com']);

        $this->send('  MARIA@Example.com ');

        Notification::assertSentOnDemandTimes(PurchaseLinksRecovered::class, 1);
    }

    public function testLeavesOutTheReleasedReservationsAndThePurchasesOfOtherAddresses(): void
    {
        Notification::fake();
        $mine = Purchase::factory()->paid()->create(['buyer_email' => 'maria@example.com']);
        Purchase::factory()->expired()->create(['buyer_email' => 'maria@example.com']);
        Purchase::factory()->paid()->create(['buyer_email' => 'joao@example.com']);

        $this->send('maria@example.com');

        Notification::assertSentOnDemand(
            PurchaseLinksRecovered::class,
            fn (PurchaseLinksRecovered $notification): bool => $notification->purchases->pluck('id')->all() === [$mine->id],
        );
    }

    public function testSendsNothingWhenTheAddressHasNoPurchases(): void
    {
        Notification::fake();
        Purchase::factory()->create(['buyer_email' => 'joao@example.com']);

        $this->send('maria@example.com');

        Notification::assertNothingSent();
    }

    public function testSendsNothingWhenTheOnlyPurchaseWasReleased(): void
    {
        Notification::fake();
        Purchase::factory()->expired()->create(['buyer_email' => 'maria@example.com']);

        $this->send('maria@example.com');

        Notification::assertNothingSent();
    }

    public function testListsOnlyTheTenNewestPurchases(): void
    {
        Notification::fake();
        $purchases = Purchase::factory()->paid()->count(12)->create(['buyer_email' => 'maria@example.com']);

        $this->send('maria@example.com');

        Notification::assertSentOnDemand(
            PurchaseLinksRecovered::class,
            fn (PurchaseLinksRecovered $notification): bool => $notification->purchases->count() === 10
                && $notification->purchases->first()->id === $purchases->last()->id,
        );
    }

    /**
     * Ask for the links with the action under test.
     */
    private function send(string $email): void
    {
        app(SendPurchaseLinksAction::class)->handle($email);
    }
}
