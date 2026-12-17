<?php

namespace App\Models;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use Database\Factories\RaffleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int|null $receiving_account_id
 * @property string $prize_name
 * @property string|null $description
 * @property RaffleStatus $status
 * @property RaffleModality|null $modality
 * @property int|null $total_numbers
 * @property int|null $number_price_cents
 * @property RaffleTier|null $tier
 * @property int $reservation_expiry_hours
 * @property int $max_simultaneous_reservations
 * @property Carbon|null $expected_draw_date
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'receiving_account_id',
    'prize_name',
    'description',
    'modality',
    'total_numbers',
    'number_price_cents',
    'reservation_expiry_hours',
    'max_simultaneous_reservations',
    'expected_draw_date',
])]
class Raffle extends Model
{
    /** @use HasFactory<RaffleFactory> */
    use HasFactory;

    /**
     * How long a reserved number is held for the buyer by default, in hours.
     */
    public const DEFAULT_RESERVATION_EXPIRY_HOURS = 1;

    /**
     * Shortest time a reserved number can be held for the buyer, in hours.
     */
    public const MIN_RESERVATION_EXPIRY_HOURS = 1;

    /**
     * Longest time a reserved number can be held for the buyer, in hours.
     */
    public const MAX_RESERVATION_EXPIRY_HOURS = 48;

    /**
     * How many numbers a buyer can have reserved at the same time by default.
     */
    public const DEFAULT_MAX_SIMULTANEOUS_RESERVATIONS = 10;

    /**
     * The default values of the attributes of a new raffle, which are the ones of the database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'reservation_expiry_hours' => self::DEFAULT_RESERVATION_EXPIRY_HOURS,
        'max_simultaneous_reservations' => self::DEFAULT_MAX_SIMULTANEOUS_RESERVATIONS,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RaffleStatus::class,
            'modality' => RaffleModality::class,
            'tier' => RaffleTier::class,
            'expected_draw_date' => 'date',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Get the company that organizes the raffle.
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Get the account where the money of the raffle sales goes.
     *
     * @return BelongsTo<ReceivingAccount, $this>
     */
    public function receivingAccount(): BelongsTo
    {
        return $this->belongsTo(ReceivingAccount::class);
    }
}
