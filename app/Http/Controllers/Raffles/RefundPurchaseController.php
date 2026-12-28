<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Tickets\RefundPurchaseAction;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class RefundPurchaseController extends Controller
{
    /**
     * Record that the money of a paid purchase was given back to the buyer, and go back to the sales.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Models\Purchase $purchase
     * @param \App\Actions\Tickets\RefundPurchaseAction $refundPurchase
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function __invoke(Company $company, Raffle $raffle, Purchase $purchase, RefundPurchaseAction $refundPurchase): RedirectResponse
    {
        Gate::authorize('manageSales', $raffle);

        $refundPurchase->handle($purchase);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.sales.refund_recorded')]);

        return back();
    }
}
