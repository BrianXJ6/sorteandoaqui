<?php

namespace App\Enums\Raffles;

enum ReportReason: string
{
    case PrizeNotDelivered = 'prize_not_delivered';
    case SuspectedScam = 'suspected_scam';
    case MisleadingInformation = 'misleading_information';
    case Other = 'other';

    /**
     * Get the name of the reason shown to people.
     *
     * @return string
     */
    public function label(): string
    {
        return __('reports.reasons.'.$this->value);
    }
}
