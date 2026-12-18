<?php

namespace App\Models;

use App\Concerns\ReloadsLocked;
use App\Enums\Tickets\PurchaseStatus;
use Database\Factories\PurchaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $raffle_id
 * @property string $token
 * @property string $buyer_name
 * @property string $buyer_email
 * @property string|null $buyer_phone
 * @property PurchaseStatus $status
 * @property int $quantity
 * @property int $amount_cents
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['buyer_name', 'buyer_email', 'buyer_phone', 'quantity', 'amount_cents', 'expires_at'])]
class Purchase extends Model
{
    /** @use HasFactory<PurchaseFactory> */
    use HasFactory;
    use ReloadsLocked;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PurchaseStatus::class,
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Get the raffle that the purchase is for.
     *
     * @return BelongsTo<Raffle, $this>
     */
    public function raffle(): BelongsTo
    {
        return $this->belongsTo(Raffle::class);
    }

    /**
     * Get the numbers that the purchase holds. A reservation of random quotas has none until it is paid.
     *
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
