<?php

namespace App\Enums\Raffles;

enum RafflePrizeKind: string
{
    case BonusNumber = 'bonus_number';
    case BuyerRanking = 'buyer_ranking';
}
