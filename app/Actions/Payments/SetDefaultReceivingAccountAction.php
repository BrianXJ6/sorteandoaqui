<?php

namespace App\Actions\Payments;

use App\Models\Company;
use App\Models\ReceivingAccount;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class SetDefaultReceivingAccountAction
{
    /**
     * Make the account the default one of its company, which leaves every other account of
     * the company as a non-default. The company row is locked so two requests cannot both
     * take the default.
     *
     * @param \App\Models\ReceivingAccount $account
     *
     * @return \App\Models\ReceivingAccount
     */
    public function handle(ReceivingAccount $account): ReceivingAccount
    {
        return DB::transaction(function () use ($account): ReceivingAccount {
            Company::query()->whereKey($account->company_id)->lockForUpdate()->firstOrFail();

            $wasDefault = (bool) $account->is_default;

            ReceivingAccount::query()
                ->where('company_id', $account->company_id)
                ->whereKeyNot($account->getKey())
                ->update(['is_default' => false]);

            $account->forceFill(['is_default' => true])->save();

            if (! $wasDefault) {
                app(AuditTrail::class)->record($account, 'receiving_account_made_default', ['is_default' => false], ['is_default' => true]);
            }

            return $account;
        });
    }
}
