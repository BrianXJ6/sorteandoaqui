<?php

namespace App\Http\Controllers\Tickets;

use App\Actions\Tickets\BuildPixPaymentAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Tickets\PurchaseResource;
use App\Models\Purchase;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseController extends Controller
{
    /**
     * Show a purchase to whoever has its secret link, with no login: the state, the countdown of a
     * reservation, the numbers and, while the purchase is reserved, the Pix payment.
     *
     * @param \App\Models\Purchase $purchase
     * @param \App\Actions\Tickets\BuildPixPaymentAction $buildPixPayment
     *
     * @return \Inertia\Response
     */
    public function show(Purchase $purchase, BuildPixPaymentAction $buildPixPayment): Response
    {
        $purchase->load(['raffle.company', 'raffle.winnerPurchase']);

        return Inertia::render('purchases/show', [
            'purchase' => PurchaseResource::make($purchase)->resolve(),
            'payment' => $buildPixPayment->handle($purchase),
        ]);
    }
}
