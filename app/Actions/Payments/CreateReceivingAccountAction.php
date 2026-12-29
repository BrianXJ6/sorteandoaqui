<?php

namespace App\Actions\Payments;

use App\DTOs\Payments\CreateReceivingAccountDto;
use App\Enums\Payments\ReceivingAccountType;
use App\Exceptions\Payments\PixKeyAlreadyRegistered;
use App\Models\Company;
use App\Models\ReceivingAccount;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class CreateReceivingAccountAction
{
    /**
     * Register a receiving account for the company. The first account of a company is always
     * the default one, and a later account becomes the default only when asked to. The company
     * row is locked so two requests cannot both register the first account or both take the default.
     *
     * @param \App\Models\Company $company
     * @param \App\DTOs\Payments\CreateReceivingAccountDto $dto
     *
     * @return \App\Models\ReceivingAccount
     *
     * @throws \App\Exceptions\Payments\PixKeyAlreadyRegistered
     */
    public function handle(Company $company, CreateReceivingAccountDto $dto): ReceivingAccount
    {
        return DB::transaction(function () use ($company, $dto): ReceivingAccount {
            Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();

            if ($company->receivingAccounts()->where('pix_key', $dto->pixKey)->exists()) {
                throw new PixKeyAlreadyRegistered();
            }

            $isDefault = $dto->makeDefault || ! $company->receivingAccounts()->exists();

            if ($isDefault) {
                $company->receivingAccounts()->update(['is_default' => false]);
            }

            $account = $company->receivingAccounts()->create([
                'type' => ReceivingAccountType::PixManual,
                'name' => $dto->name,
                'pix_key_type' => $dto->pixKeyType,
                'pix_key' => $dto->pixKey,
                'holder_name' => $dto->holderName,
                'city' => $dto->city,
                'is_default' => $isDefault,
            ]);

            app(AuditTrail::class)->record($account, 'receiving_account_created', [], $account->only(['name', 'pix_key_type', 'pix_key', 'holder_name', 'city', 'is_default']));

            return $account;
        });
    }
}
