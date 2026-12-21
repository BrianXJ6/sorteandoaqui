<?php

namespace App\Http\Controllers\Tickets;

use App\Actions\Tickets\ReportPaymentAction;
use App\Http\Controllers\Controller;
use App\Models\Purchase;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ReportPaymentController extends Controller
{
    /**
     * Register that the buyer says the payment was made, which tells the organizer to check it.
     *
     * @param \App\Models\Purchase $purchase
     * @param \App\Actions\Tickets\ReportPaymentAction $reportPayment
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function __invoke(Purchase $purchase, ReportPaymentAction $reportPayment): RedirectResponse
    {
        $reportPayment->handle($purchase);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('tickets.payment_reported')]);

        return back();
    }
}
