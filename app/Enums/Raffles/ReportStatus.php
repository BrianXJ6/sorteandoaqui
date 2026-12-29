<?php

namespace App\Enums\Raffles;

enum ReportStatus: string
{
    case Open = 'open';
    case Dismissed = 'dismissed';
    case Escalated = 'escalated';

    /**
     * Get the name of the status shown to the Support.
     *
     * @return string
     */
    public function label(): string
    {
        return __('reports.statuses.'.$this->value);
    }
}
