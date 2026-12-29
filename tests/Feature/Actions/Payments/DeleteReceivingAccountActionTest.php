<?php

namespace Tests\Feature\Actions\Payments;

use App\Actions\Payments\DeleteReceivingAccountAction;
use App\Exceptions\Payments\ReceivingAccountInUse;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;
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

    public function testRecordsTheRemovalWithWhatTheAccountWasInTheAuditTrail(): void
    {
        config(['audit.console' => true]);
        $account = ReceivingAccount::factory()->default()->create(['name' => 'Nubank', 'pix_key' => 'chave-da-conta']);
        $organizer = User::factory()->create();
        $this->actingAs($organizer);

        app(DeleteReceivingAccountAction::class)->handle($account);

        $audit = Audit::query()->where('event', 'receiving_account_deleted')->sole();
        $this->assertSame([$account->id, $organizer->id], [$audit->auditable_id, $audit->user_id]);
        $this->assertSame('Nubank', $audit->old_values['name']);
        $this->assertSame('chave-da-conta', $audit->old_values['pix_key']);
        $this->assertSame([], $audit->new_values);
    }

    public function testAccountThatCannotBeRemovedLeavesNoTrace(): void
    {
        config(['audit.console' => true]);
        $account = ReceivingAccount::factory()->default()->create();
        Raffle::factory()->active()->create(['company_id' => $account->company_id, 'receiving_account_id' => $account->id]);

        try {
            app(DeleteReceivingAccountAction::class)->handle($account);
            $this->fail('An account in use was removed.');
        } catch (ReceivingAccountInUse) {
            $this->assertSame(0, Audit::query()->count());
        }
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

    public function testDoesNotDeleteAnAccountThatAPublishedRaffleUses(): void
    {
        $account = ReceivingAccount::factory()->default()->create();
        Raffle::factory()->active()->for($account->company)->create(['receiving_account_id' => $account->id]);

        try {
            app(DeleteReceivingAccountAction::class)->handle($account);

            $this->fail('An account used by a published raffle was deleted.');
        } catch (ReceivingAccountInUse $exception) {
            $this->assertSame('receiving_account', $exception->field());
        }

        $this->assertDatabaseHas('receiving_accounts', ['id' => $account->id]);
    }

    public function testDetachesTheDraftsThatPointToTheDeletedAccount(): void
    {
        $account = ReceivingAccount::factory()->default()->create();
        $draft = Raffle::factory()->for($account->company)->create(['receiving_account_id' => $account->id]);

        app(DeleteReceivingAccountAction::class)->handle($account);

        $this->assertDatabaseMissing('receiving_accounts', ['id' => $account->id]);
        $this->assertNull($draft->fresh()->receiving_account_id);
    }

    public function testKeepsTheRafflesThatUseAnotherAccount(): void
    {
        $company = Company::factory()->create();
        $default = ReceivingAccount::factory()->for($company)->default()->create();
        $other = ReceivingAccount::factory()->for($company)->create();
        $raffle = Raffle::factory()->active()->for($company)->create(['receiving_account_id' => $default->id]);

        app(DeleteReceivingAccountAction::class)->handle($other);

        $this->assertSame($default->id, $raffle->fresh()->receiving_account_id);
    }

    public function testDoesNotDeleteAnAccountThatAClosedRaffleUses(): void
    {
        $account = ReceivingAccount::factory()->default()->create();
        Raffle::factory()->closed()->for($account->company)->create(['receiving_account_id' => $account->id]);

        $this->expectException(ReceivingAccountInUse::class);

        app(DeleteReceivingAccountAction::class)->handle($account);
    }
}
