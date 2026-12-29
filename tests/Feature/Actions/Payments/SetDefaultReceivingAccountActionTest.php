<?php

namespace Tests\Feature\Actions\Payments;

use App\Actions\Payments\SetDefaultReceivingAccountAction;
use App\Models\Company;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;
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

    public function testRecordsTheChangeOfTheDefaultAndNothingWhenItDidNotChange(): void
    {
        config(['audit.console' => true]);
        $company = Company::factory()->create();
        $current = ReceivingAccount::factory()->for($company)->default()->create();
        $chosen = ReceivingAccount::factory()->for($company)->create();
        $organizer = User::factory()->create();
        $this->actingAs($organizer);

        app(SetDefaultReceivingAccountAction::class)->handle($chosen);
        app(SetDefaultReceivingAccountAction::class)->handle($chosen->fresh());

        $audit = Audit::query()->where('event', 'receiving_account_made_default')->sole();
        $this->assertSame([$chosen->id, $organizer->id], [$audit->auditable_id, $audit->user_id]);
        $this->assertSame(['is_default' => false], $audit->old_values);
        $this->assertSame(['is_default' => true], $audit->new_values);
        $this->assertNotNull($current->id);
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
