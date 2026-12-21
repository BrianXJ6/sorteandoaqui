<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Tickets\RejectPaymentAction;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class RejectPaymentController extends Controller
{
    /**
     * Say that the payment of a purchase under review was not found, which releases its numbers and tells the buyer.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Models\Purchase $purchase
     * @param \App\Actions\Tickets\RejectPaymentAction $rejectPayment
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function __invoke(Company $company, Raffle $raffle, Purchase $purchase, RejectPaymentAction $rejectPayment): RedirectResponse
    {
        Gate::authorize('manageSales', $raffle);

        $rejectPayment->handle($purchase);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.sales.payment_not_found')]);

        return back();
    }
}
