<?php

namespace App\Enums\Companies;

enum CompanyRole: string
{
    case Owner = 'owner';
    case Collaborator = 'collaborator';
}
