<?php

namespace App\Models;

use App\Concerns\ReloadsLocked;
use App\Enums\Payments\ActivationChargeStatus;
use Database\Factories\ActivationChargeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $raffle_id
 * @property string $reference
 * @property int $amount_cents
 * @property ActivationChargeStatus $status
 * @property string|null $gateway_payment_id
 * @property string|null $qr_code
 * @property string|null $ticket_url
 * @property Carbon $expires_at
 * @property Carbon|null $paid_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ActivationCharge extends Model
{
    /** @use HasFactory<ActivationChargeFactory> */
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
            'status' => ActivationChargeStatus::class,
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * Get the raffle whose activation this charge pays.
     *
     * @return BelongsTo<Raffle, $this>
     */
    public function raffle(): BelongsTo
    {
        return $this->belongsTo(Raffle::class);
    }

    /**
     * Determine whether the charge is still waiting for the payment and can still be paid, which is when the
     * PIX did not expire.
     *
     * @return bool
     */
    public function isPayable(): bool
    {
        return $this->status === ActivationChargeStatus::Pending && $this->expires_at->isFuture();
    }
}
