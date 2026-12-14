<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use RefreshDatabase;

    public function testCreatesCompanyWithNameAndSlug(): void
    {
        Company::create(['name' => 'Padaria do Zé', 'slug' => 'padaria-do-ze']);

        $this->assertDatabaseHas('companies', [
            'name' => 'Padaria do Zé',
            'slug' => 'padaria-do-ze',
        ]);
    }

    public function testRejectsTwoCompaniesWithTheSameSlug(): void
    {
        Company::factory()->create(['slug' => 'padaria-do-ze']);

        $this->expectException(QueryException::class);

        Company::factory()->create(['slug' => 'padaria-do-ze']);
    }
}
