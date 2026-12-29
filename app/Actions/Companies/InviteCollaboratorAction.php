<?php

namespace App\Actions\Companies;

use App\Exceptions\Companies\AlreadyMember;
use App\Exceptions\Companies\TooManyMembers;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Notifications\Companies\CompanyInvitationSent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class InviteCollaboratorAction
{
    /**
     * Invite someone by e-mail to be a collaborator of the company. The person does not need an account yet. The e-mail is kept in lowercase, and
     * someone who is already a member cannot be invited. Inviting again an e-mail that has an open invitation sends a new one with a new token
     * and a new deadline instead of a second invitation, so the old link stops working. The company has at most five people, counting the
     * owner and the invitations still open, and the company row is locked so two invitations together cannot pass it. Only the hash of the token
     * is saved, and the token goes in the e-mail.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\User $inviter the owner who invites
     * @param string $email
     *
     * @return \App\Models\CompanyInvitation
     *
     * @throws \App\Exceptions\Companies\AlreadyMember
     * @throws \App\Exceptions\Companies\TooManyMembers
     */
    public function handle(Company $company, User $inviter, string $email): CompanyInvitation
    {
        $email = mb_strtolower(trim($email));

        return DB::transaction(function () use ($company, $inviter, $email): CompanyInvitation {
            $company = Company::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();

            if ($company->members()->whereRaw('lower(users.email) = ?', [$email])->exists()) {
                throw new AlreadyMember();
            }

            $open = $company->invitations()->where('email', $email)->first();

            if ($open === null && $this->people($company) >= Company::MAX_MEMBERS) {
                throw new TooManyMembers();
            }

            $token = Str::random(40);

            $invitation = $open ?? new CompanyInvitation();
            $invitation->forceFill([
                'company_id' => $company->id,
                'email' => $email,
                'token_hash' => CompanyInvitation::hashOf($token),
                'invited_by' => $inviter->id,
                'expires_at' => Carbon::now()->addDays(CompanyInvitation::VALIDITY_DAYS),
                'accepted_at' => null,
            ])->save();

            Notification::route('mail', $email)->notify(new CompanyInvitationSent($company, $inviter->name, $token));

            return $invitation;
        });
    }

    /**
     * Count the people of the company: its members and the invitations that can still be accepted.
     *
     * @param \App\Models\Company $company
     *
     * @return int
     */
    private function people(Company $company): int
    {
        return $company->members()->count()
            + $company->invitations()->whereNull('accepted_at')->where('expires_at', '>', Carbon::now())->count();
    }
}
