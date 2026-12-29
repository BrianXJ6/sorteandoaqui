<?php

namespace App\Models;

use App\Concerns\ReloadsLocked;
use App\Enums\Payments\ActivationChargeStatus;
use App\Enums\Raffles\BonusReveal;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\RaffleTier;
use App\Enums\Tickets\PurchaseStatus;
use Carbon\CarbonInterface;
use Database\Factories\RaffleFactory;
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
 * @property int $company_id
 * @property string $slug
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
 * @property bool $is_listed
 * @property int|null $winning_number
 * @property int|null $winner_purchase_id
 * @property Carbon|null $drawn_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $time_cap_warned_at
 * @property BonusReveal $bonus_reveal
 * @property string|null $draw_note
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
    'is_listed',
    'expected_draw_date',
])]
class Raffle extends Model implements AuditableContract
{
    /** @use HasFactory<RaffleFactory> */
    use HasFactory;
    use Auditable;
    use ReloadsLocked;

    /**
     * The events that are audited by the model itself: none, since the edits of a draft are not worth keeping. What is
     * audited is the correction that the support makes to a published raffle, which the action records as an event of its own.
     *
     * @var array<int, string>
     */
    protected $auditEvents = [];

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
     * Longest note about how the draw was done, in characters, such as the link of the live or the contest of the
     * Federal Lottery.
     */
    public const DRAW_NOTE_MAX_LENGTH = 500;

    /**
     * Longest reason for a correction that the support makes to the locked fields, in characters, which stays in the audit trail.
     */
    public const CORRECTION_REASON_MAX_LENGTH = 500;

    /**
     * How many months a raffle can stay on sale without a result before it is cancelled, so no raffle hangs there forever.
     */
    public const TIME_CAP_MONTHS = 6;

    /**
     * How many days before the time limit the organizer is warned.
     */
    public const TIME_CAP_WARNING_DAYS = 30;

    /**
     * Longest name of the main prize, in characters.
     */
    public const PRIZE_NAME_MAX_LENGTH = 100;

    /**
     * Smallest and largest quantity of numbers of a raffle. The documentation does not set them, so they
     * are technical limits: the largest is the one the legacy system offered.
     */
    public const MIN_TOTAL_NUMBERS = 2;

    public const MAX_TOTAL_NUMBERS = 100_000;

    /**
     * Smallest and largest price of a number, in cents, as technical limits too.
     */
    public const MIN_NUMBER_PRICE_CENTS = 1;

    public const MAX_NUMBER_PRICE_CENTS = 1_000_000;

    /**
     * The first number of a raffle. The numbers go from 0 to the total minus 1, which matches the last
     * digits of the Federal Lottery that the external draw uses.
     */
    public const FIRST_NUMBER = 0;

    /**
     * The most numbers a buyer can pick in one request, which is the size of the grid of a raffle of fixed
     * numbers.
     */
    public const MAX_FIXED_NUMBERS = RaffleModality::FIXED_NUMBERS_MAX;

    /**
     * The quantities of quotas offered as shortcuts at the full price, when the organizer did not register
     * packages. A shortcut bigger than the total of the raffle is not offered.
     *
     * @var array<int, int>
     */
    public const DEFAULT_QUOTA_SHORTCUTS = [10, 50, 100];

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
     * Build the public slug of a new raffle from its prize: the name written as a slug and a short random
     * suffix, such as cesta-de-cafe-k3x9ab. The suffix makes the address hard to guess and keeps two
     * raffles of the same prize apart, and it is tried again until no other raffle has it. The slug never
     * changes afterwards, so the links that were already shared keep working.
     *
     * @param string $prizeName
     *
     * @return string
     */
    public static function uniqueSlugFor(string $prizeName): string
    {
        $base = Str::slug($prizeName) ?: 'sorteio';

        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (static::query()->where('slug', $slug)->exists());

        return $slug;
    }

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
            'drawn_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'time_cap_warned_at' => 'datetime',
            'bonus_reveal' => BonusReveal::class,
            'is_listed' => 'boolean',
        ];
    }

    /**
     * Determine whether the raffle is still a draft, which is when every field can be changed.
     *
     * @return bool
     */
    public function isDraft(): bool
    {
        return $this->status === RaffleStatus::Draft;
    }

    /**
     * Get the potential revenue of the raffle in cents, which is the price of a number times the
     * quantity of numbers, or null while the second step is not done.
     *
     * @return int|null
     */
    public function potentialRevenueCents(): ?int
    {
        if ($this->total_numbers === null || $this->number_price_cents === null) {
            return null;
        }

        return $this->total_numbers * $this->number_price_cents;
    }

    /**
     * Determine whether a charge of the activation fee was paid for an amount that covers the fee of the raffle as it is now.
     * A payment that was made for less, because the numbers or the price changed afterwards, does not count, and neither does
     * a charge that is pending, expired or cancelled.
     *
     * @return bool
     */
    public function activationFeeIsPaid(): bool
    {
        return $this->activationCharges()
            ->where('status', ActivationChargeStatus::Paid)
            ->where('amount_cents', '>=', (int) $this->activationFeeCents())
            ->exists();
    }

    /**
     * Get the photos of the prize, the first one sent being the cover.
     *
     * @return HasMany<RafflePhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(RafflePhoto::class)->orderBy('id');
    }

    /**
     * Get the reports that visitors made about the raffle.
     *
     * @return HasMany<RaffleReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(RaffleReport::class);
    }

    /**
     * Get the packages of quotas of the raffle, which are shortcuts and promotions of the raffles of random quotas.
     *
     * @return HasMany<RafflePackage, $this>
     */
    public function packages(): HasMany
    {
        return $this->hasMany(RafflePackage::class);
    }

    /**
     * Get what a purchase of the given quantity of quotas costs, in cents. A quantity that is exactly a package costs what the package
     * costs, a promotion or not, and any other quantity costs the quantity times the price. Packages are not combined.
     *
     * @param int $quantity
     *
     * @return int
     */
    public function priceFor(int $quantity): int
    {
        $package = $this->packages()->where('quantity', $quantity)->first();

        return $package?->priceCents($this) ?? $quantity * (int) $this->number_price_cents;
    }

    /**
     * Get the extra prizes of the raffle, the bonus numbers and the places of the ranking of buyers.
     *
     * @return HasMany<RafflePrize, $this>
     */
    public function extraPrizes(): HasMany
    {
        return $this->hasMany(RafflePrize::class);
    }

    /**
     * Get the charges of the activation fee that were asked from the gateway for this raffle.
     *
     * @return HasMany<ActivationCharge, $this>
     */
    public function activationCharges(): HasMany
    {
        return $this->hasMany(ActivationCharge::class);
    }

    /**
     * Get the activation fee of the raffle in cents: zero for the Free tier, the fee of its band of potential
     * revenue otherwise, or null while the tier is not known.
     *
     * @return int|null
     */
    public function activationFeeCents(): ?int
    {
        $revenueCents = $this->potentialRevenueCents();

        if ($this->tier === null || $revenueCents === null) {
            return null;
        }

        return $this->tier === RaffleTier::Free ? 0 : RaffleTier::activationFeeCents($revenueCents);
    }

    /**
     * Write an amount in cents the way people read money in Brazil, with a comma for the cents and dots
     * between the thousands, such as 1.234,56. It has no currency sign, so the screen decides where it goes.
     *
     * @param int $cents
     *
     * @return string
     */
    public static function formatReais(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.');
    }

    /**
     * Turn a price typed in reais, with a dot or a comma, into cents: "5,5" is 550 and "12.30" is 1230. It expects the text to
     * have been validated as at most two decimal places, which is what the forms that take a price do.
     *
     * @param string $price
     *
     * @return int
     */
    public static function parseReais(string $price): int
    {
        [$reais, $cents] = array_pad(explode('.', str_replace(',', '.', $price)), 2, '0');

        return (int) $reais * 100 + (int) str_pad($cents, 2, '0');
    }

    /**
     * Get the last number of the raffle, or null while its quantity of numbers is not set.
     *
     * @return int|null
     */
    public function lastNumber(): ?int
    {
        return $this->total_numbers === null ? null : self::FIRST_NUMBER + $this->total_numbers - 1;
    }

    /**
     * Write a number the way buyers see it, padded with zeros to the width of the last number, such
     * as 07 for a raffle of 100 numbers and 007 for one of 1.000.
     *
     * @param int $number
     *
     * @return string
     */
    public function formatNumber(int $number): string
    {
        return str_pad((string) $number, strlen((string) $this->lastNumber()), '0', STR_PAD_LEFT);
    }

    /**
     * Determine whether the raffle exists for the public: it is on sale, it was closed and shows its result, or it was cancelled
     * and says so, so the link that was shared never leads to a page that looks broken. A draft does not exist for the public.
     *
     * @return bool
     */
    public function isPublic(): bool
    {
        return in_array($this->status, [RaffleStatus::Active, RaffleStatus::Closed, RaffleStatus::Cancelled], true);
    }

    /**
     * Get the moment when the raffle reaches the time limit and is cancelled if it has no result yet: six months after it was
     * published, or null while it was not published.
     *
     * @return \Carbon\CarbonInterface|null
     */
    public function timeCapAt(): ?CarbonInterface
    {
        return $this->published_at?->copy()->addMonthsNoOverflow(self::TIME_CAP_MONTHS);
    }

    /**
     * Determine whether the organizer cancelled the raffle, which stops its sales for good.
     *
     * @return bool
     */
    public function isCancelled(): bool
    {
        return $this->status === RaffleStatus::Cancelled;
    }

    /**
     * Determine whether the organizer already declared the result, which closes the raffle for good.
     *
     * @return bool
     */
    public function isClosed(): bool
    {
        return $this->status === RaffleStatus::Closed;
    }

    /**
     * Get the purchase that holds the number that was drawn, once the result was declared.
     *
     * @return BelongsTo<Purchase, $this>
     */
    public function winnerPurchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class, 'winner_purchase_id');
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
     * Get the purchases made for the raffle, whatever their status.
     *
     * @return HasMany<Purchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /**
     * Get the numbers of the raffle that are held by a purchase, which are the ones that are not free.
     *
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * Count the numbers of the raffle by what happened to them: the sold ones, which belong to paid
     * purchases, the held ones, which belong to purchases that are reserved or under review and can still
     * be released, and the available ones, which are the rest. Expired purchases count for nothing. It is
     * the same count for both modalities, because the quantity of a purchase is the quantity of numbers
     * or quotas it holds.
     *
     * @return array{total: int, sold: int, held: int, available: int}
     */
    public function availability(): array
    {
        $quantities = $this->purchases()
            ->whereIn('status', [PurchaseStatus::Paid, ...PurchaseStatus::unpaid()])
            ->groupBy('status')
            ->selectRaw('status, SUM(quantity) as quantity')
            ->pluck('quantity', 'status');

        $sold = (int) $quantities->get(PurchaseStatus::Paid->value, 0);
        $held = (int) $quantities->get(PurchaseStatus::Reserved->value, 0) + (int) $quantities->get(PurchaseStatus::UnderReview->value, 0);

        return [
            'total' => $this->total_numbers,
            'sold' => $sold,
            'held' => $held,
            'available' => max(0, $this->total_numbers - $sold - $held),
        ];
    }

    /**
     * Get the state of each number that someone holds, which is the state of its purchase: reserved,
     * under review or paid. A number that is not in the list is free. It does not say who holds a number.
     *
     * @return array<int, PurchaseStatus>
     */
    public function numberStates(): array
    {
        return $this->tickets()
            ->join('purchases', 'purchases.id', '=', 'tickets.purchase_id')
            ->pluck('purchases.status', 'tickets.number')
            ->map(fn (string $status): PurchaseStatus => PurchaseStatus::from($status))
            ->all();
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
