<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\ReceivingAccount;
use App\Models\User;

class ReceivingAccountPolicy
{
    /**
     * Determine whether the user can see the receiving accounts of the company. Only the owner can,
     * because the accounts say where the money of the sales goes and a collaborator has no access
     * to billing.
     *
     * @param \App\Models\User $user
     * @param \App\Models\Company $company
     *
     * @return bool
     */
    public function viewAny(User $user, Company $company): bool
    {
        return $company->isOwnedBy($user);
    }

    /**
     * Determine whether the user can register a receiving account for the company.
     *
     * @param \App\Models\User $user
     * @param \App\Models\Company $company
     *
     * @return bool
     */
    public function create(User $user, Company $company): bool
    {
        return $company->isOwnedBy($user);
    }

    /**
     * Determine whether the user can make the account the default one of its company.
     *
     * @param \App\Models\User $user
     * @param \App\Models\ReceivingAccount $account
     *
     * @return bool
     */
    public function setDefault(User $user, ReceivingAccount $account): bool
    {
        return $account->company->isOwnedBy($user);
    }

    /**
     * Determine whether the user can delete the account.
     *
     * @param \App\Models\User $user
     * @param \App\Models\ReceivingAccount $account
     *
     * @return bool
     */
    public function delete(User $user, ReceivingAccount $account): bool
    {
        return $account->company->isOwnedBy($user);
    }
}
