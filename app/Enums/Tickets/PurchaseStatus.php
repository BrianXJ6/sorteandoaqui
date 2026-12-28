<?php

namespace App\Enums\Tickets;

enum PurchaseStatus: string
{
    case Reserved = 'reserved';
    case UnderReview = 'under_review';
    case Paid = 'paid';
    case Expired = 'expired';
    case Released = 'released';
    case Refunded = 'refunded';

    /**
     * Get the name of the status shown to the buyer.
     *
     * @return string
     */
    public function label(): string
    {
        return __('tickets.statuses.'.$this->value);
    }

    /**
     * Get the statuses of a purchase that was not paid yet but still holds numbers or quotas: the
     * reserved ones, which expire, and the ones under review, which wait for the organizer. These are
     * the ones that count for the reservation limit of a buyer.
     *
     * @return array<int, self>
     */
    public static function unpaid(): array
    {
        return [self::Reserved, self::UnderReview];
    }
}
