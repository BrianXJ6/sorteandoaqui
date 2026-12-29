<?php

namespace App\Http\Controllers\Companies;

use App\Actions\Companies\AcceptInvitationAction;
use App\Http\Controllers\Controller;
use App\Models\CompanyInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    /**
     * Show an invitation to the person who opened its link, once they signed in: the company that invited, the e-mail it is for and whether it can
     * still be accepted by this account. A token that opens nothing is not found.
     *
     * @param \Illuminate\Http\Request $request
     * @param string $token
     *
     * @return \Inertia\Response
     */
    public function show(Request $request, string $token): Response
    {
        $invitation = CompanyInvitation::findByToken($token) ?? abort(404);
        $invitation->loadMissing('company');

        return Inertia::render('invitations/show', [
            'token' => $token,
            'company' => $invitation->company->name,
            'email' => $invitation->email,
            'usable' => $invitation->isPending(),
            'for_this_account' => mb_strtolower($request->user()->email) === $invitation->email,
        ]);
    }

    /**
     * Accept the invitation with the account that is signed in and open the company.
     *
     * @param \Illuminate\Http\Request $request
     * @param string $token
     * @param \App\Actions\Companies\AcceptInvitationAction $accept
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function accept(Request $request, string $token, AcceptInvitationAction $accept): RedirectResponse
    {
        $invitation = CompanyInvitation::findByToken($token) ?? abort(404);

        $company = $accept->handle($invitation, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.team.accepted')]);

        return to_route('company.dashboard', $company);
    }
}
