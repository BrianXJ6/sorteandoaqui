<?php

namespace App\Enums\Payments;

enum ActivationChargeStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
}
