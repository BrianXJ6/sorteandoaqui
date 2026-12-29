<?php

namespace App\Models;

use App\Concerns\ReloadsLocked;
use App\Enums\Raffles\ReportReason;
use App\Enums\Raffles\ReportStatus;
use Database\Factories\RaffleReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $raffle_id
 * @property ReportReason $reason
 * @property string $message
 * @property string|null $reporter_email
 * @property ReportStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property Carbon|null $organizer_notified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RaffleReport extends Model
{
    /** @use HasFactory<RaffleReportFactory> */
    use HasFactory;
    use ReloadsLocked;

    public const MESSAGE_MIN_LENGTH = 10;

    public const MESSAGE_MAX_LENGTH = 1000;

    public const NOTE_MAX_LENGTH = 500;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => ReportReason::class,
            'status' => ReportStatus::class,
            'reviewed_at' => 'datetime',
            'organizer_notified_at' => 'datetime',
        ];
    }

    /**
     * Get the raffle that was reported.
     *
     * @return BelongsTo<Raffle, $this>
     */
    public function raffle(): BelongsTo
    {
        return $this->belongsTo(Raffle::class);
    }

    /**
     * Get the person of the Support or the Admin who analyzed the report.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
