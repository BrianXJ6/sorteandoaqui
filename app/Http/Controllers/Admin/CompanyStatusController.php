<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Companies\ChangeCompanyStatusAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangeCompanyStatusRequest;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class CompanyStatusController extends Controller
{
    /**
     * Suspend, block or reactivate an account, with the reason that the organizer will read. The parameter is not named
     * "company" on purpose: that name only finds the companies of the person who is signed in, and the Admin needs to find
     * any account.
     *
     * @param \App\Http\Requests\Admin\ChangeCompanyStatusRequest $request
     * @param \App\Models\Company $managedCompany
     * @param \App\Actions\Companies\ChangeCompanyStatusAction $changeCompanyStatus
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function __invoke(ChangeCompanyStatusRequest $request, Company $managedCompany, ChangeCompanyStatusAction $changeCompanyStatus): RedirectResponse
    {
        $company = $changeCompanyStatus->handle($managedCompany, $request->getDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.company_status.changed', [
            'company' => $company->name,
            'status' => mb_strtolower($company->status->label()),
        ])]);

        return back();
    }
}
