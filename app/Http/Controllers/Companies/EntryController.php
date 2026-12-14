<?php

namespace App\Http\Controllers\Companies;

use App\Actions\Companies\ResolveEntryCompanyAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EntryController extends Controller
{
    /**
     * Send the signed-in user to the dashboard of the company they enter.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Actions\Companies\ResolveEntryCompanyAction $resolveEntryCompany
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function __invoke(Request $request, ResolveEntryCompanyAction $resolveEntryCompany): RedirectResponse
    {
        return to_route('company.dashboard', $resolveEntryCompany->handle($request->user()));
    }
}
