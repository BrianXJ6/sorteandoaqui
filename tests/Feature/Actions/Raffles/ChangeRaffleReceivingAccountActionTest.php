<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\ChangeRaffleReceivingAccountAction;
use App\Exceptions\Raffles\RaffleFieldsLocked;
use App\Exceptions\Raffles\ReceivingAccountNotInCompany;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

class ChangeRaffleReceivingAccountActionTest extends TestCase
{
    use RefreshDatabase;

    public function testChoosesAnotherAccountOfTheCompanyForADraft(): void
    {
        $company = Company::factory()->create();
        $current = ReceivingAccount::factory()->for($company)->default()->create();
        $chosen = ReceivingAccount::factory()->for($company)->create();
        $raffle = Raffle::factory()->for($company)->create(['receiving_account_id' => $current->id]);

        $result = $this->change($raffle, $chosen);

        $this->assertTrue($result->is($raffle));
        $this->assertSame($chosen->id, $raffle->fresh()->receiving_account_id);
    }

    public function testRecordsWhereTheMoneyWentBeforeAndWhereItGoesNow(): void
    {
        config(['audit.console' => true]);
        $company = Company::factory()->create();
        $current = ReceivingAccount::factory()->for($company)->default()->create(['name' => 'Antiga', 'pix_key' => 'chave-antiga']);
        $chosen = ReceivingAccount::factory()->for($company)->create(['name' => 'Nova', 'pix_key' => 'chave-nova']);
        $raffle = Raffle::factory()->for($company)->create(['receiving_account_id' => $current->id]);
        $organizer = User::factory()->create();
        $this->actingAs($organizer);

        $this->change($raffle, $chosen);

        $audit = Audit::query()->where('event', 'receiving_account_changed')->sole();
        $this->assertSame([$raffle->id, $organizer->id], [$audit->auditable_id, $audit->user_id]);
        $this->assertSame(['name' => 'Antiga', 'pix_key' => 'chave-antiga'], $audit->old_values);
        $this->assertSame(['name' => 'Nova', 'pix_key' => 'chave-nova'], $audit->new_values);
    }

    public function testARefusedChangeLeavesNoTrace(): void
    {
        config(['audit.console' => true]);
        $raffle = Raffle::factory()->active()->create();
        $foreign = ReceivingAccount::factory()->create();

        try {
            $this->change($raffle, $foreign);
        } catch (\Throwable) {
        }

        $this->assertSame(0, Audit::query()->count());
    }

    public function testChoosesAnAccountForADraftThatHadNone(): void
    {
        $company = Company::factory()->create();
        $account = ReceivingAccount::factory()->for($company)->default()->create();
        $raffle = Raffle::factory()->for($company)->create();

        $this->change($raffle, $account);

        $this->assertSame($account->id, $raffle->fresh()->receiving_account_id);
    }

    public function testRejectsAnAccountOfAnotherCompany(): void
    {
        $raffle = Raffle::factory()->create();
        $foreign = ReceivingAccount::factory()->default()->create();

        try {
            $this->change($raffle, $foreign);

            $this->fail('The money of a raffle was sent to the account of another company.');
        } catch (ReceivingAccountNotInCompany $exception) {
            $this->assertSame('receiving_account_id', $exception->field());
        }

        $this->assertNull($raffle->fresh()->receiving_account_id);
    }

    public function testLocksTheAccountOfAPublishedRaffle(): void
    {
        $company = Company::factory()->create();
        $current = ReceivingAccount::factory()->for($company)->default()->create();
        $other = ReceivingAccount::factory()->for($company)->create();
        $raffle = Raffle::factory()->active()->for($company)->create(['receiving_account_id' => $current->id]);

        try {
            $this->change($raffle, $other);

            $this->fail('The account of a published raffle was changed.');
        } catch (RaffleFieldsLocked $exception) {
            $this->assertSame('receiving_account_id', $exception->field());
        }

        $this->assertSame($current->id, $raffle->fresh()->receiving_account_id);
    }

    public function testSeesThatTheRaffleWasPublishedByAConcurrentRequest(): void
    {
        $company = Company::factory()->create();
        $account = ReceivingAccount::factory()->for($company)->default()->create();
        $raffle = Raffle::factory()->for($company)->create();
        Raffle::query()->whereKey($raffle->id)->update(['status' => 'active']);

        $this->expectException(RaffleFieldsLocked::class);

        $this->change($raffle, $account);
    }

    /**
     * Run the action under test.
     */
    private function change(Raffle $raffle, ReceivingAccount $account): Raffle
    {
        return app(ChangeRaffleReceivingAccountAction::class)->handle($raffle, $account);
    }
}
