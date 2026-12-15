<?php

namespace App\Http\Controllers\Companies;

use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\UpdateCompanyProfileRequest;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CompanyProfileController extends Controller
{
    /**
     * Show the profile of the company that buyers see.
     *
     * @param \App\Models\Company $company
     *
     * @return \Inertia\Response
     */
    public function edit(Company $company): Response
    {
        Gate::authorize('update', $company);

        return Inertia::render('company-profile/edit', [
            'company' => $company->only(['name', 'slug']),
        ]);
    }

    /**
     * Change the display name of the company. The slug stays the same, so the links already shared
     * keep working.
     *
     * @param \App\Http\Requests\Companies\UpdateCompanyProfileRequest $request
     * @param \App\Models\Company $company
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(UpdateCompanyProfileRequest $request, Company $company): RedirectResponse
    {
        $company->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.profile.updated')]);

        return back();
    }
}
