<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyRole;
use App\Exceptions\Companies\NewOwnerHasTooManyCompanies;
use App\Exceptions\Companies\NewOwnerMustBeACollaborator;
use App\Exceptions\Companies\OnlyTheOwnerCanTransfer;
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
     * person who receives it must not already own as many companies as one person may (the row of that person is locked while it is counted, so
     * a company created at the same time cannot slip past the limit). The new owner is told by e-mail.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\User $from the current owner
     * @param \App\Models\User $to the collaborator who becomes the owner
     *
     * @return void
     *
     * @throws \App\Exceptions\Companies\OnlyTheOwnerCanTransfer
     * @throws \App\Exceptions\Companies\NewOwnerMustBeACollaborator
     * @throws \App\Exceptions\Companies\NewOwnerHasTooManyCompanies
     */
    public function handle(Company $company, User $from, User $to): void
    {
        DB::transaction(function () use ($company, $from, $to): void {
            Company::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();

            $isOwner = $company->members()->wherePivot('role', CompanyRole::Owner)->whereKey($from->id)->exists();
            $isCollaborator = $company->members()->wherePivot('role', CompanyRole::Collaborator)->whereKey($to->id)->exists();

            if (! $isOwner) {
                throw new OnlyTheOwnerCanTransfer();
            }

            if (! $isCollaborator) {
                throw new NewOwnerMustBeACollaborator();
            }

            User::query()->whereKey($to->id)->lockForUpdate()->firstOrFail();

            if ($to->companies()->wherePivot('role', CompanyRole::Owner)->count() >= Company::MAX_OWNED_PER_PERSON) {
                throw new NewOwnerHasTooManyCompanies();
            }

            $company->members()->updateExistingPivot($to->id, ['role' => CompanyRole::Owner->value]);
            $company->members()->updateExistingPivot($from->id, ['role' => CompanyRole::Collaborator->value]);

            $to->notify(new OwnershipTransferred($company, $from->name));
        });
    }
}
