<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyRole;
use App\Exceptions\Companies\OwnerCannotLeave;
use App\Models\Company;
use App\Models\User;

class LeaveCompanyAction
{
    /**
     * Create the action.
     *
     * @param \App\Actions\Companies\RemoveCollaboratorAction $removeCollaborator
     *
     * @return void
     */
    public function __construct(private readonly RemoveCollaboratorAction $removeCollaborator)
    {
    }

    /**
     * Let a collaborator leave the company on their own, which is the same as being removed, with nothing that they did deleted, since the raffles
     * belong to the company. The owner cannot leave, because the company would have no owner, and passes the ownership on first.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\User $user
     *
     * @return void
     *
     * @throws \App\Exceptions\Companies\OwnerCannotLeave
     */
    public function handle(Company $company, User $user): void
    {
        if ($company->members()->wherePivot('role', CompanyRole::Owner)->whereKey($user->id)->exists()) {
            throw new OwnerCannotLeave();
        }

        $this->removeCollaborator->handle($company, $user);
    }
}
