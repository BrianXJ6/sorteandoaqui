<?php

namespace App\Models;

use App\Concerns\ReloadsLocked;
use App\Enums\Companies\CompanyRole;
use App\Enums\Companies\CompanyStatus;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property CompanyStatus $status
 * @property string|null $status_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'slug'])]
class Company extends Model implements AuditableContract
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;
    use Auditable;
    use ReloadsLocked;

    /**
     * Longest reason for the status of an account, in characters, which the organizer reads.
     */
    public const STATUS_REASON_MAX_LENGTH = 500;

    /**
     * The attributes that are audited: only the status and its reason, so the trail shows who cut an account off and why,
     * without recording every change of the profile.
     *
     * @var array<int, string>
     */
    protected $auditInclude = ['status', 'status_reason'];

    /**
     * The events that are audited: a change, since an account is created active and the creation says nothing.
     *
     * @var array<int, string>
     */
    protected $auditEvents = ['updated'];

    /**
     * Get the attributes that should be cast. The status is never mass assigned: only the action that changes it,
     * with a reason, writes it.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
        ];
    }

    /**
     * Determine whether the account can operate, which only an active one can.
     *
     * @return bool
     */
    public function canOperate(): bool
    {
        return $this->status->canOperate();
    }

    /**
     * Get the route key for the model.
     *
     * @return string
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Get the users that belong to the company, with their role.
     *
     * @return BelongsToMany<User, $this, CompanyMember>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_members')
            ->using(CompanyMember::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * The most people a company can have, counting the owner and the invitations that are still open.
     */
    public const MAX_MEMBERS = 5;

    /**
     * The most companies that one person can own, so nobody multiplies accounts to get around the limits of a company.
     */
    public const MAX_OWNED_PER_PERSON = 3;

    /**
     * Get the invitations that the company sent.
     *
     * @return HasMany<CompanyInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(CompanyInvitation::class);
    }

    /**
     * Determine whether the user is an owner of the company.
     *
     * @param \App\Models\User $user
     *
     * @return bool
     */
    public function isOwnedBy(User $user): bool
    {
        return $this->members()
            ->wherePivot('role', CompanyRole::Owner)
            ->whereKey($user->getKey())
            ->exists();
    }

    /**
     * Determine whether the user belongs to the company with any role.
     *
     * @param \App\Models\User $user
     *
     * @return bool
     */
    public function hasMember(User $user): bool
    {
        return $this->members()->whereKey($user->getKey())->exists();
    }

    /**
     * Determine whether the company has the minimum profile that a raffle needs to be published:
     * a display name, which always exists because it is required, and a receiving account.
     *
     * @return bool
     */
    public function hasMinimumProfile(): bool
    {
        return $this->receivingAccounts()->exists();
    }

    /**
     * Get the raffles that the company organizes.
     *
     * @return HasMany<Raffle, $this>
     */
    public function raffles(): HasMany
    {
        return $this->hasMany(Raffle::class);
    }

    /**
     * Get the accounts where the company receives the money of its sales.
     *
     * @return HasMany<ReceivingAccount, $this>
     */
    public function receivingAccounts(): HasMany
    {
        return $this->hasMany(ReceivingAccount::class);
    }
}
