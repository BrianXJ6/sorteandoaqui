<?php

namespace App\DTOs\Payments;

use App\Enums\Payments\PixKeyType;
use Spatie\LaravelData\Data;

class CreateReceivingAccountDto extends Data
{
    /**
     * Create the DTO.
     *
     * @param string $name
     * @param \App\Enums\Payments\PixKeyType $pixKeyType
     * @param string $pixKey
     * @param string $holderName
     * @param string $city
     * @param bool $makeDefault
     *
     * @return void
     */
    public function __construct(
        public readonly string $name,
        public readonly PixKeyType $pixKeyType,
        public readonly string $pixKey,
        public readonly string $holderName,
        public readonly string $city,
        public readonly bool $makeDefault = false,
    ) {
    }
}
