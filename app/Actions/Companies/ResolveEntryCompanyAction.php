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
     * Resolve the company a user enters after signing in: the one they used last, when it can still operate, or else the first one
     * they joined that can, so a person with an account that was suspended lands in one that works. When none can operate, the one
     * they used last, or the first, so they see why. A new personal company is created when they do not have any yet.
     *
     * @param \App\Models\User $user
     *
     * @return \App\Models\Company
     */
    public function handle(User $user): Company
    {
        $companies = $user->companies()->orderBy('company_members.id')->get();

        if ($companies->isEmpty()) {
            return $this->createPersonalCompany->handle($user);
        }

        $last = $companies->firstWhere('id', $user->last_company_id);

        if ($last instanceof Company && $last->canOperate()) {
            return $last;
        }

        return $companies->first(fn (Company $company): bool => $company->canOperate()) ?? $last ?? $companies->firstOrFail();
    }
}
