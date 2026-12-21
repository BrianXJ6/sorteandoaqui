<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Tickets\MarkPurchaseAsPaidAction;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ConfirmPaymentController extends Controller
{
    /**
     * Confirm that a purchase was paid, after the organizer checked the payment in the bank statement.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Models\Purchase $purchase
     * @param \App\Actions\Tickets\MarkPurchaseAsPaidAction $markPurchaseAsPaid
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function __invoke(Company $company, Raffle $raffle, Purchase $purchase, MarkPurchaseAsPaidAction $markPurchaseAsPaid): RedirectResponse
    {
        Gate::authorize('manageSales', $raffle);

        $markPurchaseAsPaid->handle($purchase);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.sales.payment_confirmed')]);

        return back();
    }
}
