<?php

namespace App\Enums\Raffles;

enum RaffleStatus: string
{
    case Draft = 'draft';
    case Active = 'active';

    /**
     * Get the name of the status shown to people.
     *
     * @return string
     */
    public function label(): string
    {
        return __('raffles.statuses.'.$this->value);
    }
}
