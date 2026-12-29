<?php

namespace App\Models;

use App\Enums\Payments\PixKeyType;
use App\Enums\Payments\ReceivingAccountType;
use Database\Factories\ReceivingAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * @property int $id
 * @property int $company_id
 * @property ReceivingAccountType $type
 * @property string $name
 * @property PixKeyType $pix_key_type
 * @property string $pix_key
 * @property string $holder_name
 * @property string $city
 * @property bool $is_default
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['type', 'name', 'pix_key_type', 'pix_key', 'holder_name', 'city', 'is_default'])]
class ReceivingAccount extends Model implements AuditableContract
{
    /** @use HasFactory<ReceivingAccountFactory> */
    use HasFactory;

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
            'type' => ReceivingAccountType::class,
            'pix_key_type' => PixKeyType::class,
            'is_default' => 'boolean',
        ];
    }

    /**
     * Get the company that owns the account.
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Get the raffles that receive their money in the account.
     *
     * @return HasMany<Raffle, $this>
     */
    public function raffles(): HasMany
    {
        return $this->hasMany(Raffle::class);
    }
}
