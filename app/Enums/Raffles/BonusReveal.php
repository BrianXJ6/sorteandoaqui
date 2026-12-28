<?php

namespace App\Enums\Raffles;

enum BonusReveal: string
{
    case Immediate = 'immediate';
    case AtClose = 'at_close';

    /**
     * Get the name of the choice shown to people.
     *
     * @return string
     */
    public function label(): string
    {
        return __('raffles.bonus_reveal.'.$this->value);
    }
}
