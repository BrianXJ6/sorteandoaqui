<?php

namespace App\Http\Controllers\Companies;

use App\Actions\Companies\InviteCollaboratorAction;
use App\Actions\Companies\RemoveCollaboratorAction;
use App\Actions\Companies\RevokeInvitationAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\InviteCollaboratorRequest;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    /**
     * Show the people of the company and the invitations that are still open. Only the owner sees it, since only the owner manages it.
     *
     * @param \App\Models\Company $company
     *
     * @return \Inertia\Response
     */
    public function index(Company $company): Response
    {
        Gate::authorize('manageMembers', $company);

        return Inertia::render('companies/team', [
            'company' => $company->only(['name', 'slug']),
            'members' => $company->members()->orderBy('company_members.id')->get()
                ->map(fn (User $member): array => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'is_owner' => $member->getAttribute('pivot')?->role->value === 'owner',
                ])
                ->all(),
            'invitations' => $company->invitations()->whereNull('accepted_at')->orderBy('id')->get()
                ->map(fn (CompanyInvitation $invitation): array => [
                    'id' => $invitation->id,
                    'email' => $invitation->email,
                    'expires_at' => $invitation->expires_at->toIso8601String(),
                    'expired' => ! $invitation->isPending(),
                ])
                ->all(),
            'limit' => Company::MAX_MEMBERS,
        ]);
    }

    /**
     * Invite someone by e-mail and go back to the list.
     *
     * @param \App\Http\Requests\Companies\InviteCollaboratorRequest $request
     * @param \App\Models\Company $company
     * @param \App\Actions\Companies\InviteCollaboratorAction $invite
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function invite(InviteCollaboratorRequest $request, Company $company, InviteCollaboratorAction $invite): RedirectResponse
    {
        $invite->handle($company, $request->user(), $request->validated('email'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.team.invited')]);

        return to_route('company.team.index', $company);
    }

    /**
     * Cancel an open invitation of the company.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\CompanyInvitation $invitation
     * @param \App\Actions\Companies\RevokeInvitationAction $revoke
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function revoke(Company $company, CompanyInvitation $invitation, RevokeInvitationAction $revoke): RedirectResponse
    {
        Gate::authorize('manageMembers', $company);
        abort_unless($invitation->company_id === $company->id, 404);

        $revoke->handle($invitation);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.team.invitation_revoked')]);

        return to_route('company.team.index', $company);
    }

    /**
     * Take a collaborator out of the company.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\User $member
     * @param \App\Actions\Companies\RemoveCollaboratorAction $remove
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function remove(Company $company, User $member, RemoveCollaboratorAction $remove): RedirectResponse
    {
        Gate::authorize('manageMembers', $company);

        $remove->handle($company, $member);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.team.member_removed')]);

        return to_route('company.team.index', $company);
    }
}
