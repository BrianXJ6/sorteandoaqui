<?php

namespace App\Http\Controllers\Companies;

use App\Actions\Payments\SetDefaultReceivingAccountAction;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\ReceivingAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class DefaultReceivingAccountController extends Controller
{
    /**
     * Make a receiving account the default one of the company.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\ReceivingAccount $receivingAccount
     * @param \App\Actions\Payments\SetDefaultReceivingAccountAction $setDefaultReceivingAccount
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function __invoke(
        Company $company,
        ReceivingAccount $receivingAccount,
        SetDefaultReceivingAccountAction $setDefaultReceivingAccount,
    ): RedirectResponse {
        Gate::authorize('setDefault', $receivingAccount);

        $setDefaultReceivingAccount->handle($receivingAccount);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('payments.receiving_accounts.default_changed')]);

        return back();
    }
}
