<?php

namespace App\Http\Controllers\Companies;

use App\Actions\Payments\CreateReceivingAccountAction;
use App\Actions\Payments\DeleteReceivingAccountAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\StoreReceivingAccountRequest;
use App\Models\Company;
use App\Models\ReceivingAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ReceivingAccountController extends Controller
{
    /**
     * Register a receiving account for the company.
     *
     * @param \App\Http\Requests\Companies\StoreReceivingAccountRequest $request
     * @param \App\Models\Company $company
     * @param \App\Actions\Payments\CreateReceivingAccountAction $createReceivingAccount
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(
        StoreReceivingAccountRequest $request,
        Company $company,
        CreateReceivingAccountAction $createReceivingAccount,
    ): RedirectResponse {
        $createReceivingAccount->handle($company, $request->getDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('payments.receiving_accounts.created')]);

        return back();
    }

    /**
     * Delete a receiving account of the company.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\ReceivingAccount $receivingAccount
     * @param \App\Actions\Payments\DeleteReceivingAccountAction $deleteReceivingAccount
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(
        Company $company,
        ReceivingAccount $receivingAccount,
        DeleteReceivingAccountAction $deleteReceivingAccount,
    ): RedirectResponse {
        Gate::authorize('delete', $receivingAccount);

        $deleteReceivingAccount->handle($receivingAccount);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('payments.receiving_accounts.deleted')]);

        return back();
    }
}
