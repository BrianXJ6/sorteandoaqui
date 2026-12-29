<?php

namespace App\Actions\Companies;

use App\DTOs\Companies\CompanyStatusChangeDto;
use App\Enums\Companies\CompanyStatus;
use App\Exceptions\Companies\CompanyStatusReasonRequired;
use App\Models\Company;
use App\Notifications\Companies\CompanyStatusChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class ChangeCompanyStatusAction
{
    /**
     * Change the status of an account: suspend it, block it or make it active again. Suspending or blocking needs a reason,
     * which the organizer reads, and making it active again clears the reason. The row is locked, so two changes at
     * the same time cannot cross, and asking for the status and reason that the account already has changes nothing.
     * The change is audited together with who made it.
     *
     * @param \App\Models\Company $company
     * @param \App\DTOs\Companies\CompanyStatusChangeDto $dto
     *
     * @return \App\Models\Company
     *
     * @throws \App\Exceptions\Companies\CompanyStatusReasonRequired
     */
    public function handle(Company $company, CompanyStatusChangeDto $dto): Company
    {
        $reason = $this->reasonFor($dto);

        return DB::transaction(function () use ($company, $dto, $reason): Company {
            $company = $company->reloadLocked();

            if ($company->status === $dto->status && $company->status_reason === $reason) {
                return $company;
            }

            $company->forceFill(['status' => $dto->status, 'status_reason' => $reason])->save();

            Notification::send($company->members()->get(), new CompanyStatusChanged($company, $dto->status, $reason));

            return $company;
        });
    }

    /**
     * Get the reason that is kept for the status: none for an active account, and for any other status the reason
     * that was given, which cannot be empty.
     *
     * @param \App\DTOs\Companies\CompanyStatusChangeDto $dto
     *
     * @return string|null
     */
    private function reasonFor(CompanyStatusChangeDto $dto): ?string
    {
        if ($dto->status === CompanyStatus::Active) {
            return null;
        }

        $reason = trim((string) $dto->reason);

        return $reason === '' ? throw new CompanyStatusReasonRequired() : $reason;
    }
}
