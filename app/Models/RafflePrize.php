<?php

namespace App\Models;

use App\Enums\Raffles\RafflePrizeKind;
use Database\Factories\RafflePrizeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $raffle_id
 * @property RafflePrizeKind $kind
 * @property string $name
 * @property int|null $number
 * @property int|null $position
 * @property int|null $winner_purchase_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RafflePrize extends Model
{
    /** @use HasFactory<RafflePrizeFactory> */
    use HasFactory;

    /**
     * The most bonus numbers a raffle can have.
     */
    public const MAX_BONUS_NUMBERS = 20;

    /**
     * The most places the ranking of buyers can reward.
     */
    public const MAX_RANKING_PLACES = 3;

    /**
     * The longest name of an extra prize.
     */
    public const NAME_MAX_LENGTH = 120;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => RafflePrizeKind::class,
        ];
    }

    /**
     * Get the purchase that won the prize, once the raffle closed, or none when nobody won it.
     *
     * @return BelongsTo<Purchase, $this>
     */
    public function winnerPurchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class, 'winner_purchase_id');
    }

    /**
     * Get the raffle that gives this prize.
     *
     * @return BelongsTo<Raffle, $this>
     */
    public function raffle(): BelongsTo
    {
        return $this->belongsTo(Raffle::class);
    }
}
