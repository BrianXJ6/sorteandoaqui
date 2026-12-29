<?php

namespace App\Http\Controllers\Companies;

use App\Actions\Companies\LeaveCompanyAction;
use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LeaveCompanyController extends Controller
{
    /**
     * Let the signed-in collaborator leave the company and go to the panel of another one, which is created for them if they have none.
     * Any member can ask, and the owner is refused with the reason.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Models\Company $company
     * @param \App\Actions\Companies\LeaveCompanyAction $leave
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function __invoke(Request $request, Company $company, LeaveCompanyAction $leave): RedirectResponse
    {
        $leave->handle($company, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.team.left')]);

        return to_route('dashboard');
    }
}
