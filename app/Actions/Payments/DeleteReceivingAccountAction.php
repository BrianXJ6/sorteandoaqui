<?php

namespace App\Actions\Payments;

use App\Models\Company;
use App\Models\ReceivingAccount;
use Illuminate\Support\Facades\DB;

class DeleteReceivingAccountAction
{
    /**
     * Delete the account. When it was the default one and the company still has other accounts,
     * the oldest of them becomes the default, so a company with accounts always has a default.
     * The company row is locked so a concurrent change cannot leave the company without one.
     *
     * @param \App\Models\ReceivingAccount $account
     *
     * @return void
     */
    public function handle(ReceivingAccount $account): void
    {
        DB::transaction(function () use ($account): void {
            Company::query()->whereKey($account->company_id)->lockForUpdate()->firstOrFail();

            $account->delete();

            if (! $account->is_default) {
                return;
            }

            ReceivingAccount::query()
                ->where('company_id', $account->company_id)
                ->orderBy('id')
                ->first()
                ?->forceFill(['is_default' => true])
                ->save();
        });
    }
}
