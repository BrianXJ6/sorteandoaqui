<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyRole;
use App\Exceptions\Companies\CannotRemoveMember;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RemoveCollaboratorAction
{
    /**
     * Take a collaborator out of the company. The owner cannot be removed, and only someone who is a collaborator of this company can be, so
     * nobody is taken out of another one. The company that the person opens when they sign in is forgotten if it was this one. Nothing the
     * person did is deleted: the raffles belong to the company.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\User $member
     *
     * @return void
     *
     * @throws \App\Exceptions\Companies\CannotRemoveMember
     */
    public function handle(Company $company, User $member): void
    {
        DB::transaction(function () use ($company, $member): void {
            $isCollaborator = $company->members()
                ->wherePivot('role', CompanyRole::Collaborator)
                ->whereKey($member->id)
                ->exists();

            if (! $isCollaborator) {
                throw new CannotRemoveMember();
            }

            $company->members()->detach($member->id);

            User::query()->whereKey($member->id)->where('last_company_id', $company->id)->update(['last_company_id' => null]);
        });
    }
}
