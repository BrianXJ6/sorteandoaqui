<?php

namespace App\Actions\Companies;

use App\Models\Company;
use App\Models\User;

class ResolveEntryCompanyAction
{
    /**
     * Create the action.
     *
     * @param \App\Actions\Companies\CreatePersonalCompanyAction $createPersonalCompany
     *
     * @return void
     */
    public function __construct(private readonly CreatePersonalCompanyAction $createPersonalCompany)
    {
    }

    /**
     * Resolve the company a user enters after signing in: the first one they
     * joined, or a new personal company when they do not have any yet.
     *
     * @param \App\Models\User $user
     *
     * @return \App\Models\Company
     */
    public function handle(User $user): Company
    {
        return $user->companies()->orderBy('company_members.id')->first()
            ?? $this->createPersonalCompany->handle($user);
    }
}
