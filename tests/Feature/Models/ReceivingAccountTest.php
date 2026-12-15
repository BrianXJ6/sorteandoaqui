<?php

namespace Tests\Feature\Models;

use App\Enums\Payments\PixKeyType;
use App\Enums\Payments\ReceivingAccountType;
use App\Models\Company;
use App\Models\ReceivingAccount;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceivingAccountTest extends TestCase
{
    use RefreshDatabase;

    public function testCastsTheStoredAttributes(): void
    {
        $account = ReceivingAccount::factory()->default()->create()->fresh();

        $this->assertSame(ReceivingAccountType::PixManual, $account->type);
        $this->assertSame(PixKeyType::Random, $account->pix_key_type);
        $this->assertTrue($account->is_default);
    }

    public function testBelongsToItsCompany(): void
    {
        $company = Company::factory()->create();
        $account = ReceivingAccount::factory()->for($company)->create();

        $this->assertTrue($account->company->is($company));
        $this->assertTrue($company->receivingAccounts->first()->is($account));
    }

    public function testRejectsTheSamePixKeyTwiceInTheSameCompany(): void
    {
        $account = ReceivingAccount::factory()->create();

        $this->expectException(QueryException::class);

        ReceivingAccount::factory()->for($account->company)->create(['pix_key' => $account->pix_key]);
    }

    public function testAllowsTheSamePixKeyInDifferentCompanies(): void
    {
        $account = ReceivingAccount::factory()->create();

        $other = ReceivingAccount::factory()->create(['pix_key' => $account->pix_key]);

        $this->assertNotSame($account->company_id, $other->company_id);
    }

    public function testDeletesTheAccountsWhenTheCompanyIsDeleted(): void
    {
        $account = ReceivingAccount::factory()->create();

        Company::findOrFail($account->company_id)->delete();

        $this->assertDatabaseMissing('receiving_accounts', ['id' => $account->id]);
    }
}
