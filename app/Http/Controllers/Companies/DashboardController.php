<?php

namespace App\Http\Controllers\Companies;

use App\Enums\Tickets\PurchaseStatus;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Database\Eloquent\Builder;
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
            'canManageTeam' => Gate::allows('manageMembers', $company),
            'profileComplete' => $company->hasMinimumProfile(),
            'raffles' => $company->raffles()
                ->withCount(['purchases as to_check_count' => fn (Builder $query) => $query->where('status', PurchaseStatus::UnderReview)])
                ->latest('id')
                ->get()
                ->map(fn (Raffle $raffle): array => [
                    ...$raffle->only(['id', 'prize_name']),
                    'status_label' => $raffle->status->label(),
                    'has_sales' => ! $raffle->isDraft(),
                    'to_check' => (int) $raffle->getAttribute('to_check_count'),
                    'tier_label' => $raffle->tier?->label(),
                ])
                ->all(),
        ]);
    }
}
