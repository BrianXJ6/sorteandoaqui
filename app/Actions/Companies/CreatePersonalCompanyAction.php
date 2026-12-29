<?php

namespace App\Actions\Companies;

use App\Models\Company;
use App\Models\User;

class CreatePersonalCompanyAction
{
    /**
     * Create the action.
     *
     * @param \App\Actions\Companies\CreateCompanyAction $createCompany
     *
     * @return void
     */
    public function __construct(private readonly CreateCompanyAction $createCompany)
    {
    }

    /**
     * Create the personal company of an individual, named after them, and make them its owner.
     *
     * @param \App\Models\User $user
     *
     * @return \App\Models\Company
     */
    public function handle(User $user): Company
    {
        return $this->createCompany->handle($user, $user->name);
    }
}
