<?php

namespace App\Http\Controllers\Companies;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show the dashboard of a company the signed-in user belongs to.
     *
     * @param \App\Models\Company $company
     *
     * @return \Inertia\Response
     */
    public function __invoke(Company $company): Response
    {
        return Inertia::render('dashboard', [
            'company' => $company->only(['name', 'slug']),
        ]);
    }
}
