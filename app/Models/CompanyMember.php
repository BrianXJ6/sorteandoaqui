<?php

namespace App\Models;

use App\Enums\Companies\CompanyRole;
use Database\Factories\CompanyMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property CompanyRole $role
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CompanyMember extends Pivot
{
    /** @use HasFactory<CompanyMemberFactory> */
    use HasFactory;

    public $incrementing = true;

    protected $table = 'company_members';

    /**
     * Get the company the membership belongs to.
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Get the user the membership belongs to.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => CompanyRole::class,
        ];
    }
}
