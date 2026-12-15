<?php

namespace Tests\Feature\Actions\Payments;

use App\Actions\Payments\DeleteReceivingAccountAction;
use App\Models\Company;
use App\Models\ReceivingAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteReceivingAccountActionTest extends TestCase
{
    use RefreshDatabase;

    public function testDeletesTheAccount(): void
    {
        $account = ReceivingAccount::factory()->default()->create();

        app(DeleteReceivingAccountAction::class)->handle($account);

        $this->assertDatabaseMissing('receiving_accounts', ['id' => $account->id]);
    }

    public function testPromotesTheOldestRemainingAccountWhenTheDefaultIsDeleted(): void
    {
        $company = Company::factory()->create();
        $default = ReceivingAccount::factory()->for($company)->default()->create();
        $oldest = ReceivingAccount::factory()->for($company)->create();
        $newest = ReceivingAccount::factory()->for($company)->create();

        app(DeleteReceivingAccountAction::class)->handle($default);

        $this->assertTrue($oldest->fresh()->is_default);
        $this->assertFalse($newest->fresh()->is_default);
    }

    public function testKeepsTheDefaultWhenAnotherAccountIsDeleted(): void
    {
        $company = Company::factory()->create();
        $default = ReceivingAccount::factory()->for($company)->default()->create();
        $other = ReceivingAccount::factory()->for($company)->create();

        app(DeleteReceivingAccountAction::class)->handle($other);

        $this->assertTrue($default->fresh()->is_default);
    }

    public function testLeavesTheCompanyWithoutAccountsWhenTheOnlyOneIsDeleted(): void
    {
        $company = Company::factory()->create();
        $account = ReceivingAccount::factory()->for($company)->default()->create();

        app(DeleteReceivingAccountAction::class)->handle($account);

        $this->assertSame(0, $company->receivingAccounts()->count());
    }

    public function testDoesNotTouchTheAccountsOfAnotherCompany(): void
    {
        $other = ReceivingAccount::factory()->create();
        $account = ReceivingAccount::factory()->default()->create();

        app(DeleteReceivingAccountAction::class)->handle($account);

        $this->assertFalse($other->fresh()->is_default);
        $this->assertDatabaseHas('receiving_accounts', ['id' => $other->id]);
    }
}
