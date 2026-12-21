<?php

namespace App\Http\Controllers\Tickets;

use App\Actions\Tickets\SendPurchaseLinksAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tickets\RecoverPurchasesRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseRecoveryController extends Controller
{
    /**
     * Show the form where a buyer who lost the e-mail asks for the links of their purchases.
     *
     * @return \Inertia\Response
     */
    public function create(): Response
    {
        return Inertia::render('purchases/recover');
    }

    /**
     * Send the links to the e-mail address, if it has purchases, and always answer the same, so the form cannot
     * be used to find out who bought something.
     *
     * @param \App\Http\Requests\Tickets\RecoverPurchasesRequest $request
     * @param \App\Actions\Tickets\SendPurchaseLinksAction $sendPurchaseLinks
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(RecoverPurchasesRequest $request, SendPurchaseLinksAction $sendPurchaseLinks): RedirectResponse
    {
        $sendPurchaseLinks->handle($request->validated('email'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('tickets.recovery_requested')]);

        return back();
    }
}
