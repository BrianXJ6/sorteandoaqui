<?php

namespace Tests\Feature\Actions\Payments;

use App\Actions\Payments\SetDefaultReceivingAccountAction;
use App\Models\Company;
use App\Models\ReceivingAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetDefaultReceivingAccountActionTest extends TestCase
{
    use RefreshDatabase;

    public function testMovesTheDefaultToTheChosenAccount(): void
    {
        $company = Company::factory()->create();
        $current = ReceivingAccount::factory()->for($company)->default()->create();
        $chosen = ReceivingAccount::factory()->for($company)->create();

        $result = app(SetDefaultReceivingAccountAction::class)->handle($chosen);

        $this->assertTrue($result->is_default);
        $this->assertTrue($chosen->fresh()->is_default);
        $this->assertFalse($current->fresh()->is_default);
        $this->assertSame(1, $company->receivingAccounts()->where('is_default', true)->count());
    }

    public function testKeepsTheDefaultWhenTheChosenAccountAlreadyIsTheDefault(): void
    {
        $company = Company::factory()->create();
        $current = ReceivingAccount::factory()->for($company)->default()->create();
        ReceivingAccount::factory()->for($company)->create();

        app(SetDefaultReceivingAccountAction::class)->handle($current);

        $this->assertTrue($current->fresh()->is_default);
        $this->assertSame(1, $company->receivingAccounts()->where('is_default', true)->count());
    }

    public function testDoesNotTouchTheDefaultOfAnotherCompany(): void
    {
        $other = ReceivingAccount::factory()->default()->create();
        $chosen = ReceivingAccount::factory()->create();

        app(SetDefaultReceivingAccountAction::class)->handle($chosen);

        $this->assertTrue($other->fresh()->is_default);
    }
}
