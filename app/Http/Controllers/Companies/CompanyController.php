<?php

namespace App\Http\Controllers\Companies;

use App\Actions\Companies\CreateCompanyAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\CreateCompanyRequest;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    /**
     * Show the form to create another company, for someone who organizes raffles for more than one name, such as an agency.
     *
     * @return \Inertia\Response
     */
    public function create(): Response
    {
        return Inertia::render('companies/create', ['limit' => Company::MAX_OWNED_PER_PERSON]);
    }

    /**
     * Create the company and open its panel.
     *
     * @param \App\Http\Requests\Companies\CreateCompanyRequest $request
     * @param \App\Actions\Companies\CreateCompanyAction $createCompany
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(CreateCompanyRequest $request, CreateCompanyAction $createCompany): RedirectResponse
    {
        $company = $createCompany->handle($request->user(), $request->validated('name'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.create.created')]);

        return to_route('company.dashboard', $company);
    }
}
