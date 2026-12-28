<?php

namespace App\Models;

use Database\Factories\RafflePackageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $raffle_id
 * @property int $quantity
 * @property int|null $total_cents
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RafflePackage extends Model
{
    /** @use HasFactory<RafflePackageFactory> */
    use HasFactory;

    /**
     * The most packages a raffle can have.
     */
    public const MAX_PACKAGES = 8;

    /**
     * The smallest quantity of a package, since one quota alone is not a package.
     */
    public const MIN_QUANTITY = 2;

    /**
     * Get the raffle that sells this package.
     *
     * @return BelongsTo<Raffle, $this>
     */
    public function raffle(): BelongsTo
    {
        return $this->belongsTo(Raffle::class);
    }

    /**
     * Get what the package costs in the raffle, which is its total value, or the quantity times the price when it has none.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return int
     */
    public function priceCents(Raffle $raffle): int
    {
        return $this->total_cents ?? $this->quantity * (int) $raffle->number_price_cents;
    }

    /**
     * Determine whether the package is a promotion, which is when it costs less than the quantity times the price.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return bool
     */
    public function isPromotion(Raffle $raffle): bool
    {
        return $this->priceCents($raffle) < $this->quantity * (int) $raffle->number_price_cents;
    }
}
