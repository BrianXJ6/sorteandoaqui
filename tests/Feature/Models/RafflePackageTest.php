<?php

namespace Tests\Feature\Models;

use App\Models\Raffle;
use App\Models\RafflePackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RafflePackageTest extends TestCase
{
    use RefreshDatabase;

    public function testWithoutATotalValueItCostsTheQuantityTimesThePrice(): void
    {
        $raffle = Raffle::factory()->create(['number_price_cents' => 25]);
        $package = RafflePackage::factory()->for($raffle)->of(50)->create();

        $this->assertSame(1_250, $package->priceCents($raffle));
        $this->assertFalse($package->isPromotion($raffle));
    }

    public function testWithALowerTotalValueItIsAPromotion(): void
    {
        $raffle = Raffle::factory()->create(['number_price_cents' => 25]);
        $package = RafflePackage::factory()->for($raffle)->of(50, 1_200)->create();

        $this->assertSame(1_200, $package->priceCents($raffle));
        $this->assertTrue($package->isPromotion($raffle));
    }

    public function testTheRaffleKnowsThePriceOfAQuantity(): void
    {
        $raffle = Raffle::factory()->create(['number_price_cents' => 25]);
        RafflePackage::factory()->for($raffle)->of(50, 1_200)->create();

        $this->assertSame(1_200, $raffle->priceFor(50));
        $this->assertSame(1_225, $raffle->priceFor(49));
        $this->assertSame(1_275, $raffle->priceFor(51));
    }

    public function testAQuantityCanOnlyBeAPackageOnceInARaffle(): void
    {
        $raffle = Raffle::factory()->create();
        RafflePackage::factory()->for($raffle)->of(50)->create();

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);

        RafflePackage::factory()->for($raffle)->of(50, 100)->create();
    }

    public function testThePackagesGoWithTheirRaffle(): void
    {
        $package = RafflePackage::factory()->create();

        Raffle::query()->whereKey($package->raffle_id)->delete();

        $this->assertDatabaseMissing('raffle_packages', ['id' => $package->id]);
    }
}
