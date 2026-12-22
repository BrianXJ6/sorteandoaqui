<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\Raffle;
use App\Models\User;

class RafflePolicy
{
    /**
     * Determine whether the user can see the raffles of the company. Any member can, because a
     * collaborator manages the raffles of the company.
     *
     * @param \App\Models\User $user
     * @param \App\Models\Company $company
     *
     * @return bool
     */
    public function viewAny(User $user, Company $company): bool
    {
        return $company->hasMember($user);
    }

    /**
     * Determine whether the user can start a raffle for the company.
     *
     * @param \App\Models\User $user
     * @param \App\Models\Company $company
     *
     * @return bool
     */
    public function create(User $user, Company $company): bool
    {
        return $company->hasMember($user);
    }

    /**
     * Determine whether the user can see the raffle.
     *
     * @param \App\Models\User $user
     * @param \App\Models\Raffle $raffle
     *
     * @return bool
     */
    public function view(User $user, Raffle $raffle): bool
    {
        return $raffle->company->hasMember($user);
    }

    /**
     * Determine whether the user can change the raffle, in the steps that its status still allows.
     *
     * @param \App\Models\User $user
     * @param \App\Models\Raffle $raffle
     *
     * @return bool
     */
    public function update(User $user, Raffle $raffle): bool
    {
        return $raffle->company->hasMember($user);
    }

    /**
     * Determine whether the user can publish the raffle.
     *
     * @param \App\Models\User $user
     * @param \App\Models\Raffle $raffle
     *
     * @return bool
     */
    public function publish(User $user, Raffle $raffle): bool
    {
        return $raffle->company->hasMember($user);
    }

    /**
     * Determine whether the user can act on the sales of the raffle: confirm a payment, say that it was not
     * found or release a reservation. Any member of the company can, because a collaborator follows the sales.
     *
     * @param \App\Models\User $user
     * @param \App\Models\Raffle $raffle
     *
     * @return bool
     */
    public function manageSales(User $user, Raffle $raffle): bool
    {
        return $raffle->company->hasMember($user);
    }

    /**
     * Determine whether the user can register the result of the raffle. Any member of the company can, because a
     * collaborator manages the raffles, and the action refuses a second result.
     *
     * @param \App\Models\User $user
     * @param \App\Models\Raffle $raffle
     *
     * @return bool
     */
    public function registerResult(User $user, Raffle $raffle): bool
    {
        return $raffle->company->hasMember($user);
    }
}
