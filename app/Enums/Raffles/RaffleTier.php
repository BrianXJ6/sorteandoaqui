<?php

namespace App\Enums\Raffles;

enum RaffleTier: string
{
    case Free = 'free';
    case Basic = 'basic';
    case Advanced = 'advanced';
}
