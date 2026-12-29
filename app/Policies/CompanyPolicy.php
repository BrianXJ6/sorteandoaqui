<?php

namespace App\Policies;

use App\Enums\Users\InternalRole;
use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    /**
     * Determine whether the user can change the profile of the company, which is the identity that
     * buyers see. Only the owner can.
     *
     * @param \App\Models\User $user
     * @param \App\Models\Company $company
     *
     * @return bool
     */
    public function update(User $user, Company $company): bool
    {
        return $company->isOwnedBy($user);
    }

    /**
     * Determine whether the user can invite and remove the people of the company, which only the owner does.
     *
     * @param \App\Models\User $user
     * @param \App\Models\Company $company
     *
     * @return bool
     */
    public function manageMembers(User $user, Company $company): bool
    {
        return $company->isOwnedBy($user);
    }

    /**
     * Determine whether the user can suspend, block or reactivate the account. Only the Admin of the platform can, and
     * being the owner of the account does not give that.
     *
     * @param \App\Models\User $user
     * @param \App\Models\Company $company
     *
     * @return bool
     */
    public function changeStatus(User $user, Company $company): bool
    {
        return $user->hasRole(InternalRole::Admin->value);
    }
}
