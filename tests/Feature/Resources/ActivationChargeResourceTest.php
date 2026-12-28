<?php

namespace Tests\Feature\Resources;

use App\Http\Resources\Payments\ActivationChargeResource;
use App\Models\ActivationCharge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ActivationChargeResourceTest extends TestCase
{
    use RefreshDatabase;

    public function testExposesOnlyWhatThePaymentScreenNeeds(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $charge = ActivationCharge::factory()->create([
            'amount_cents' => 25_000,
            'qr_code' => '00020126pixcode',
            'ticket_url' => 'https://www.mercadopago.com.br/payments/1/ticket',
            'expires_at' => Carbon::parse('2027-01-16 12:00:00'),
        ]);

        $data = (new ActivationChargeResource($charge))->resolve();

        $this->assertSame(
            ['amount', 'expires_at', 'is_payable', 'qr_code', 'qr_svg', 'status', 'ticket_url'],
            collect($data)->keys()->sort()->values()->all(),
        );
        $this->assertSame('250,00', $data['amount']);
        $this->assertSame('pending', $data['status']);
        $this->assertTrue($data['is_payable']);
        $this->assertSame('00020126pixcode', $data['qr_code']);
        $this->assertStringContainsString('<svg', $data['qr_svg']);
        $this->assertSame('2027-01-16T12:00:00-03:00', $data['expires_at']);
    }

    public function testAChargeThatCannotBePaidSaysSo(): void
    {
        $this->assertFalse((new ActivationChargeResource(ActivationCharge::factory()->expired()->create()))->resolve()['is_payable']);
        $this->assertFalse((new ActivationChargeResource(ActivationCharge::factory()->paid()->create()))->resolve()['is_payable']);
    }

    public function testAChargeWithoutAQrCodeHasNoImage(): void
    {
        $data = (new ActivationChargeResource(ActivationCharge::factory()->create(['qr_code' => null])))->resolve();

        $this->assertNull($data['qr_svg']);
        $this->assertNull($data['qr_code']);
    }
}
