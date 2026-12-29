<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyRole;
use App\Exceptions\Companies\EmailNotVerified;
use App\Exceptions\Companies\InvitationForAnotherEmail;
use App\Exceptions\Companies\InvitationNotUsable;
use App\Exceptions\Companies\TooManyMembers;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Notifications\Companies\CompanyMemberJoined;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AcceptInvitationAction
{
    /**
     * Make the person a collaborator of the company that invited them. It only works for the account of the invited e-mail, and with that
     * e-mail confirmed, so a link that reached someone else is of no use. An invitation that expired, was already used or was cancelled is
     * refused, and accepting it twice does not add the person twice. The company row is locked, as in the invitation, so the limit of people
     * holds even when two people accept together. Whoever was already a member only has the invitation closed, never a second role.
     *
     * @param \App\Models\CompanyInvitation $invitation
     * @param \App\Models\User $user
     *
     * @return \App\Models\Company the company the person joined
     *
     * @throws \App\Exceptions\Companies\InvitationNotUsable
     * @throws \App\Exceptions\Companies\InvitationForAnotherEmail
     * @throws \App\Exceptions\Companies\EmailNotVerified
     * @throws \App\Exceptions\Companies\TooManyMembers
     */
    public function handle(CompanyInvitation $invitation, User $user): Company
    {
        if (mb_strtolower($user->email) !== $invitation->email) {
            throw new InvitationForAnotherEmail();
        }

        if (! $user->hasVerifiedEmail()) {
            throw new EmailNotVerified();
        }

        return DB::transaction(function () use ($invitation, $user): Company {
            $company = Company::query()->whereKey($invitation->company_id)->lockForUpdate()->firstOrFail();
            $invitation = CompanyInvitation::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail();

            if (! $invitation->isPending()) {
                throw new InvitationNotUsable();
            }

            if (! $company->hasMember($user)) {
                if ($company->members()->count() >= Company::MAX_MEMBERS) {
                    throw new TooManyMembers();
                }

                $company->members()->attach($user->id, ['role' => CompanyRole::Collaborator->value]);

                $company->members()->wherePivot('role', CompanyRole::Owner)->get()
                    ->each(fn (User $owner) => $owner->notify(new CompanyMemberJoined($company, $user->name, $user->email)));
            }

            $invitation->forceFill(['accepted_at' => Carbon::now()])->save();

            return $company;
        });
    }
}
