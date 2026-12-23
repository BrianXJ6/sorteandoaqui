<?php

namespace App\Http\Resources\Companies;

use App\Enums\Companies\CompanyRole;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the Admin sees of an account in the administration list: who it is, who owns it, its status and the reason, and how
 * many raffles it has. It needs the members of the account and the count of its raffles loaded, and it gives no financial
 * data.
 *
 * @property Company $resource
 */
class AdminCompanyResource extends JsonResource
{
    /**
     * Transform the account into a row of the administration list.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $company = $this->resource;
        $owner = $company->members->first(function (User $member): bool {
            $pivot = $member->getAttribute('pivot');

            return $pivot instanceof CompanyMember && $pivot->role === CompanyRole::Owner;
        });

        return [
            'name' => $company->name,
            'slug' => $company->slug,
            'owner_name' => $owner?->name,
            'owner_email' => $owner?->email,
            'status' => $company->status->value,
            'status_label' => $company->status->label(),
            'status_reason' => $company->status_reason,
            'raffles_count' => (int) $company->getAttribute('raffles_count'),
            'created_at' => $company->created_at?->toIso8601String(),
        ];
    }
}
