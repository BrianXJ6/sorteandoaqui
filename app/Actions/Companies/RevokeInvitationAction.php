<?php

namespace App\Actions\Companies;

use App\Models\CompanyInvitation;

class RevokeInvitationAction
{
    /**
     * Cancel an invitation that was not accepted, so its link stops working. An invitation that was already accepted stays as the record of
     * how the person came in, and cancelling it does nothing.
     *
     * @param \App\Models\CompanyInvitation $invitation
     *
     * @return void
     */
    public function handle(CompanyInvitation $invitation): void
    {
        if ($invitation->accepted_at === null) {
            $invitation->delete();
        }
    }
}
