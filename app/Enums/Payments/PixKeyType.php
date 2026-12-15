<?php

namespace App\Enums\Payments;

enum PixKeyType: string
{
    case Cpf = 'cpf';
    case Cnpj = 'cnpj';
    case Phone = 'phone';
    case Email = 'email';
    case Random = 'random';
}
