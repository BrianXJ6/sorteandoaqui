<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Raffles\ChangeRaffleReceivingAccountAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Raffles\ChangeRaffleReceivingAccountRequest;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class RaffleReceivingAccountController extends Controller
{
    /**
     * Choose the receiving account where the money of the raffle sales goes.
     *
     * @param \App\Http\Requests\Raffles\ChangeRaffleReceivingAccountRequest $request
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Raffles\ChangeRaffleReceivingAccountAction $changeRaffleReceivingAccount
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(
        ChangeRaffleReceivingAccountRequest $request,
        Company $company,
        Raffle $raffle,
        ChangeRaffleReceivingAccountAction $changeRaffleReceivingAccount,
    ): RedirectResponse {
        $changeRaffleReceivingAccount->handle(
            $raffle,
            $company->receivingAccounts()->findOrFail($request->integer('receiving_account_id')),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.receiving_account_changed')]);

        return back();
    }
}
