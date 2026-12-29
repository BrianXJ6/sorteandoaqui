<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Raffles\CreateRaffleReportAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Raffles\StoreRaffleReportRequest;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class RaffleReportController extends Controller
{
    /**
     * Receive a report made on the public page of a raffle and go back to the page. It needs no account and is limited by the rate
     * limiter, so one address cannot flood the Support.
     *
     * @param \App\Http\Requests\Raffles\StoreRaffleReportRequest $request
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Raffles\CreateRaffleReportAction $createReport
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(StoreRaffleReportRequest $request, Raffle $raffle, CreateRaffleReportAction $createReport): RedirectResponse
    {
        $createReport->handle($raffle, $request->getDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('reports.sent')]);

        return to_route('raffles.public', $raffle->slug);
    }
}
