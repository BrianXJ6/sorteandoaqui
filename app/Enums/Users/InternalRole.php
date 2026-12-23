<?php

namespace App\Enums\Users;

enum InternalRole: string
{
    case Admin = 'admin';
    case Support = 'support';
    case Seller = 'seller';

    /**
     * Get the name of the role shown to people.
     *
     * @return string
     */
    public function label(): string
    {
        return __('admin.roles.'.$this->value);
    }
}
