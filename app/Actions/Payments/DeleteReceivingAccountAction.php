<?php

namespace App\Actions\Payments;

use App\Enums\Raffles\RaffleStatus;
use App\Exceptions\Payments\ReceivingAccountInUse;
use App\Models\Company;
use App\Models\ReceivingAccount;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class DeleteReceivingAccountAction
{
    /**
     * Delete the account. An account that receives the money of a raffle that is on sale or closed cannot be deleted,
     * while the drafts that point to it are left without an account, because the default one is used
     * when they are published. When it was the default one and the company still has other accounts,
     * the oldest of them becomes the default, so a company with accounts always has a default.
     * The company row is locked so a concurrent change cannot leave the company without one.
     *
     * @param \App\Models\ReceivingAccount $account
     *
     * @return void
     *
     * @throws \App\Exceptions\Payments\ReceivingAccountInUse
     */
    public function handle(ReceivingAccount $account): void
    {
        DB::transaction(function () use ($account): void {
            Company::query()->whereKey($account->company_id)->lockForUpdate()->firstOrFail();

            if ($account->raffles()->whereIn('status', [RaffleStatus::Active, RaffleStatus::Closed])->exists()) {
                throw new ReceivingAccountInUse();
            }

            $account->raffles()->update(['receiving_account_id' => null]);

            app(AuditTrail::class)->record($account, 'receiving_account_deleted', $account->only(['name', 'pix_key_type', 'pix_key', 'holder_name', 'city', 'is_default']), []);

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
