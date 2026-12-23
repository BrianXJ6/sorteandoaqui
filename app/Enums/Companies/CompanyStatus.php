<?php

namespace App\Enums\Companies;

enum CompanyStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Blocked = 'blocked';

    /**
     * Get the name of the status shown to people.
     *
     * @return string
     */
    public function label(): string
    {
        return __('companies.statuses.'.$this->value);
    }

    /**
     * Determine whether the account can operate: only an active one can. A suspended or a blocked account is out of the
     * organizer's area and does not sell.
     *
     * @return bool
     */
    public function canOperate(): bool
    {
        return $this === self::Active;
    }
}
