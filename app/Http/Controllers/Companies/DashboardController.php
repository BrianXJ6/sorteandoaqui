<?php

namespace App\Http\Controllers\Companies;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show the dashboard of a company the signed-in user belongs to, with its raffles, the newest first.
     *
     * @param \App\Models\Company $company
     *
     * @return \Inertia\Response
     */
    public function __invoke(Company $company): Response
    {
        return Inertia::render('dashboard', [
            'company' => $company->only(['name', 'slug']),
            'canManage' => Gate::allows('update', $company),
            'profileComplete' => $company->hasMinimumProfile(),
            'raffles' => $company->raffles()
                ->latest('id')
                ->get()
                ->map(fn (Raffle $raffle): array => [
                    ...$raffle->only(['id', 'prize_name']),
                    'status_label' => $raffle->status->label(),
                    'tier_label' => $raffle->tier?->label(),
                ])
                ->all(),
        ]);
    }
}
