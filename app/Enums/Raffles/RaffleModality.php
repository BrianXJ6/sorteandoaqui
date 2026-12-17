<?php

namespace App\Enums\Raffles;

enum RaffleModality: string
{
    case FixedNumbers = 'fixed_numbers';
    case RandomQuotas = 'random_quotas';
}
