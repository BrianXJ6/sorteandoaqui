<?php

namespace Tests\Feature\Enums;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Users\InternalRole;
use Tests\TestCase;

class CompanyStatusTest extends TestCase
{
    public function testOnlyAnActiveAccountCanOperate(): void
    {
        $this->assertTrue(CompanyStatus::Active->canOperate());
        $this->assertFalse(CompanyStatus::Suspended->canOperate());
        $this->assertFalse(CompanyStatus::Blocked->canOperate());
    }

    public function testNamesEveryStatusForPeople(): void
    {
        $this->assertSame('Ativa', CompanyStatus::Active->label());
        $this->assertSame('Suspensa', CompanyStatus::Suspended->label());
        $this->assertSame('Bloqueada', CompanyStatus::Blocked->label());
    }

    public function testNamesEveryInternalRoleForPeople(): void
    {
        $this->assertSame('Admin', InternalRole::Admin->label());
        $this->assertSame('Suporte', InternalRole::Support->label());
        $this->assertSame('Vendedor', InternalRole::Seller->label());
    }
}
