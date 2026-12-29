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
use Illuminate\Support\Str;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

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
 * @property Carbon|null $reported_at
 * @property Carbon|null $last_reminder_at
 * @property Carbon|null $refunded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['buyer_name', 'buyer_email', 'buyer_phone', 'quantity', 'amount_cents', 'expires_at'])]
class Purchase extends Model implements AuditableContract
{
    /** @use HasFactory<PurchaseFactory> */
    use HasFactory;
    use ReloadsLocked;

    use Auditable;

    /**
     * The events that the model audits by itself: none. What is audited is recorded by the actions as events of their own, with the values that
     * matter, so a change that nobody cares about never fills the trail.
     *
     * @var array<int, string>
     */
    protected $auditEvents = [];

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
            'reported_at' => 'datetime',
            'last_reminder_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    /**
     * Get the identifier that goes in the Pix payment of the purchase, so the organizer can find the payment in
     * the bank statement: SA and the number of the purchase with zeros, such as SA00000042. It is not the token,
     * which gives access to the purchase and has to stay secret, and it has only letters and digits, as the Pix
     * standard requires.
     *
     * @return string
     */
    public function txid(): string
    {
        return 'SA'.str_pad((string) $this->id, 8, '0', STR_PAD_LEFT);
    }

    /**
     * Get the name of the buyer in the short form that the public may see, the first name and the initial of the last
     * one, such as "Maria S.", so nobody is exposed by their full name. A single name stays as it is.
     *
     * @return string
     */
    public function publicBuyerName(): string
    {
        $names = preg_split('/\s+/u', trim($this->buyer_name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($names) < 2) {
            return $names[0] ?? '';
        }

        return $names[0].' '.Str::upper(Str::substr($names[count($names) - 1], 0, 1)).'.';
    }

    /**
     * Get the extra prizes that this purchase won when the raffle closed.
     *
     * @return HasMany<RafflePrize, $this>
     */
    public function wonExtraPrizes(): HasMany
    {
        return $this->hasMany(RafflePrize::class, 'winner_purchase_id');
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
