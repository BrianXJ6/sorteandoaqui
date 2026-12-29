<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyRole;
use App\Exceptions\Companies\NewOwnerMustBeACollaborator;
use App\Models\Company;
use App\Models\User;
use App\Notifications\Companies\OwnershipTransferred;
use Illuminate\Support\Facades\DB;

class TransferOwnershipAction
{
    /**
     * Pass the ownership of the company to one of its collaborators: they become the owner and the one who passes it becomes a collaborator, so
     * the company always has exactly one owner. Only a collaborator of this company can receive it, and the two changes happen together. The
     * company row is locked, and the roles are checked again inside, so two transfers at the same time cannot leave two owners or none. The
     * new owner is told by e-mail.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\User $from the current owner
     * @param \App\Models\User $to the collaborator who becomes the owner
     *
     * @return void
     *
     * @throws \App\Exceptions\Companies\NewOwnerMustBeACollaborator
     */
    public function handle(Company $company, User $from, User $to): void
    {
        DB::transaction(function () use ($company, $from, $to): void {
            Company::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();

            $isOwner = $company->members()->wherePivot('role', CompanyRole::Owner)->whereKey($from->id)->exists();
            $isCollaborator = $company->members()->wherePivot('role', CompanyRole::Collaborator)->whereKey($to->id)->exists();

            if (! $isOwner || ! $isCollaborator) {
                throw new NewOwnerMustBeACollaborator();
            }

            $company->members()->updateExistingPivot($to->id, ['role' => CompanyRole::Owner->value]);
            $company->members()->updateExistingPivot($from->id, ['role' => CompanyRole::Collaborator->value]);

            $to->notify(new OwnershipTransferred($company, $from->name));
        });
    }
}
