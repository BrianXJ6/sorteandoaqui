<?php

namespace App\DTOs\Companies;

use App\Enums\Companies\CompanyStatus;
use Spatie\LaravelData\Data;

class CompanyStatusChangeDto extends Data
{
    /**
     * Create the DTO with the status that the administration chooses and the reason that goes with it.
     *
     * @param \App\Enums\Companies\CompanyStatus $status
     * @param string|null $reason
     *
     * @return void
     */
    public function __construct(
        public readonly CompanyStatus $status,
        public readonly ?string $reason = null,
    ) {
    }
}
