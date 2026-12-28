<?php

namespace Tests\Feature\Tickets;

use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportPaymentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testPutsTheReservationUnderReviewForAnyoneWithTheLink(): void
    {
        $purchase = Purchase::factory()->create();

        $this->from('/compra/'.$purchase->token)
            ->post(route('purchases.report-payment', $purchase->token))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/compra/'.$purchase->token);

        $fresh = $purchase->fresh();
        $this->assertSame(PurchaseStatus::UnderReview, $fresh->status);
        $this->assertNull($fresh->expires_at);
    }

    public function testChangesNothingWhenReportedTwice(): void
    {
        $purchase = Purchase::factory()->create();

        $this->post(route('purchases.report-payment', $purchase->token));
        $this->post(route('purchases.report-payment', $purchase->token))->assertSessionHasNoErrors();

        $this->assertSame(PurchaseStatus::UnderReview, $purchase->fresh()->status);
    }

    public function testExplainsThatAReleasedReservationCannotBeReported(): void
    {
        $purchase = Purchase::factory()->expired()->create();

        $this->post(route('purchases.report-payment', $purchase->token))
            ->assertSessionHasErrors(['purchase' => 'Esta reserva venceu e os números voltaram a ficar livres. Faça uma nova reserva.']);

        $this->assertSame(PurchaseStatus::Expired, $purchase->fresh()->status);
    }

    public function testExplainsThatARefundedPurchaseCannotBeReported(): void
    {
        $purchase = Purchase::factory()->refunded()->create();

        $this->post(route('purchases.report-payment', $purchase->token))
            ->assertSessionHasErrors(['purchase' => 'O estorno desta compra já foi registrado.']);

        $this->assertSame(PurchaseStatus::Refunded, $purchase->fresh()->status);
    }

    public function testExplainsThatAPaidPurchaseCannotBeReported(): void
    {
        $purchase = Purchase::factory()->paid()->create();

        $this->post(route('purchases.report-payment', $purchase->token))
            ->assertSessionHasErrors(['purchase' => 'Esta compra já foi paga.']);
    }

    public function testAnUnknownLinkIsNotFound(): void
    {
        $this->post('/compra/'.str_repeat('a', 40).'/paguei')->assertNotFound();
    }

    public function testCannotBeReachedByTheNumericId(): void
    {
        $purchase = Purchase::factory()->create();

        $this->post('/compra/'.$purchase->id.'/paguei')->assertNotFound();

        $this->assertSame(PurchaseStatus::Reserved, $purchase->fresh()->status);
    }

    public function testKeepsTheReportOutOfSearchEngines(): void
    {
        $purchase = Purchase::factory()->create();

        $this->post(route('purchases.report-payment', $purchase->token))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
