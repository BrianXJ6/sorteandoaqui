<?php

namespace App\Models;

use Database\Factories\RafflePhotoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $raffle_id
 * @property string $path
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RafflePhoto extends Model
{
    /** @use HasFactory<RafflePhotoFactory> */
    use HasFactory;

    /**
     * The most photos a raffle can have.
     */
    public const MAX_PER_RAFFLE = 5;

    /**
     * The biggest photo that can be sent, in kilobytes.
     */
    public const MAX_SIZE_KB = 3072;

    /**
     * Get the raffle that the photo belongs to.
     *
     * @return BelongsTo<Raffle, $this>
     */
    public function raffle(): BelongsTo
    {
        return $this->belongsTo(Raffle::class);
    }

    /**
     * Get the address where the photo can be seen, which is public because the public page shows it.
     *
     * @return string
     */
    public function url(): string
    {
        return Storage::url($this->path);
    }
}
