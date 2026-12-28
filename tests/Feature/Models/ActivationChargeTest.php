<?php

namespace Tests\Feature\Models;

use App\Enums\Payments\ActivationChargeStatus;
use App\Models\ActivationCharge;
use App\Models\Raffle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ActivationChargeTest extends TestCase
{
    use RefreshDatabase;

    public function testBelongsToARaffleThatKnowsItsCharges(): void
    {
        $charge = ActivationCharge::factory()->create();

        $this->assertTrue($charge->raffle->is($charge->raffle));
        $this->assertTrue($charge->raffle->activationCharges()->get()->contains($charge));
    }

    public function testAPendingChargeThatDidNotExpireCanStillBePaid(): void
    {
        $this->assertTrue(ActivationCharge::factory()->make()->isPayable());
    }

    public function testAPendingChargeBecomesUnpayableExactlyWhenItsPixExpires(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 12:00:00'));
        $charge = ActivationCharge::factory()->make(['expires_at' => Carbon::parse('2027-01-10 12:30:00')]);

        $this->assertTrue($charge->isPayable());

        $this->travelTo(Carbon::parse('2027-01-10 12:30:00'));

        $this->assertFalse($charge->isPayable());
    }

    public function testAChargeThatIsNotPendingCannotBePaid(): void
    {
        foreach ([ActivationCharge::factory()->paid(), ActivationCharge::factory()->expired(), ActivationCharge::factory()->cancelled()] as $factory) {
            $this->assertFalse($factory->make()->isPayable());
        }
    }

    public function testTheReferenceAndTheGatewayPaymentAreUnique(): void
    {
        $charge = ActivationCharge::factory()->create();

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);

        ActivationCharge::factory()->create(['reference' => $charge->reference]);
    }

    public function testTheStatusIsCastToTheEnum(): void
    {
        $this->assertSame(ActivationChargeStatus::Pending, ActivationCharge::factory()->create()->fresh()->status);
    }

    public function testAChargeIsRemovedWithItsRaffle(): void
    {
        $charge = ActivationCharge::factory()->create();

        Raffle::query()->whereKey($charge->raffle_id)->delete();

        $this->assertDatabaseMissing('activation_charges', ['id' => $charge->id]);
    }
}
