<?php

namespace Tests\Feature\Actions\Payments;

use App\Actions\Payments\CreateReceivingAccountAction;
use App\DTOs\Payments\CreateReceivingAccountDto;
use App\Enums\Payments\PixKeyType;
use App\Enums\Payments\ReceivingAccountType;
use App\Exceptions\Payments\PixKeyAlreadyRegistered;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\ReceivingAccount;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

class CreateReceivingAccountActionTest extends TestCase
{
    use RefreshDatabase;

    public function testRegistersAManualPixAccountForTheCompany(): void
    {
        $company = Company::factory()->create();

        $account = $this->action()->handle($company, $this->dto(['pixKey' => '52998224725', 'pixKeyType' => PixKeyType::Cpf]));

        $this->assertTrue($account->company->is($company));
        $this->assertSame(ReceivingAccountType::PixManual, $account->type);
        $this->assertSame(PixKeyType::Cpf, $account->pix_key_type);
        $this->assertDatabaseHas('receiving_accounts', [
            'id' => $account->id,
            'name' => 'Conta principal',
            'pix_key' => '52998224725',
            'holder_name' => 'Maria Silva',
            'city' => 'Recife',
        ]);
    }

    public function testRecordsTheNewAccountInTheAuditTrailWithItsKey(): void
    {
        config(['audit.console' => true]);
        $member = CompanyMember::factory()->owner()->create();
        $this->actingAs($member->user);

        $account = $this->action()->handle($member->company, $this->dto(['name' => 'Nubank', 'pixKey' => '52998224725', 'pixKeyType' => PixKeyType::Cpf]));

        $audit = Audit::query()->where('event', 'receiving_account_created')->sole();
        $this->assertSame([$account->id, $member->user_id], [$audit->auditable_id, $audit->user_id]);
        $this->assertSame([], $audit->old_values);
        $this->assertSame('52998224725', $audit->new_values['pix_key']);
        $this->assertSame('Nubank', $audit->new_values['name']);
    }

    public function testMakesTheFirstAccountTheDefaultEvenWhenNotAskedTo(): void
    {
        $company = Company::factory()->create();

        $account = $this->action()->handle($company, $this->dto(['makeDefault' => false]));

        $this->assertTrue($account->is_default);
    }

    public function testKeepsTheCurrentDefaultWhenALaterAccountDoesNotAskForIt(): void
    {
        $company = Company::factory()->create();
        $current = ReceivingAccount::factory()->for($company)->default()->create();

        $account = $this->action()->handle($company, $this->dto(['makeDefault' => false]));

        $this->assertFalse($account->is_default);
        $this->assertTrue($current->fresh()->is_default);
    }

    public function testMovesTheDefaultToTheNewAccountWhenAskedTo(): void
    {
        $company = Company::factory()->create();
        $current = ReceivingAccount::factory()->for($company)->default()->create();

        $account = $this->action()->handle($company, $this->dto(['makeDefault' => true]));

        $this->assertTrue($account->is_default);
        $this->assertFalse($current->fresh()->is_default);
        $this->assertSame(1, $company->receivingAccounts()->where('is_default', true)->count());
    }

    public function testDoesNotTouchTheDefaultOfAnotherCompany(): void
    {
        $other = ReceivingAccount::factory()->default()->create();

        $this->action()->handle(Company::factory()->create(), $this->dto(['makeDefault' => true]));

        $this->assertTrue($other->fresh()->is_default);
    }

    public function testRejectsAPixKeyAlreadyRegisteredInTheCompany(): void
    {
        $company = Company::factory()->create();
        $existing = ReceivingAccount::factory()->for($company)->default()->create();

        try {
            $this->action()->handle($company, $this->dto(['pixKey' => $existing->pix_key, 'makeDefault' => true]));

            $this->fail('The duplicated Pix key was accepted.');
        } catch (PixKeyAlreadyRegistered $exception) {
            $this->assertSame('pix_key', $exception->field());
        }

        $this->assertSame(1, $company->receivingAccounts()->count());
        $this->assertTrue($existing->fresh()->is_default);
    }

    public function testAcceptsAPixKeyThatAnotherCompanyAlreadyUses(): void
    {
        $existing = ReceivingAccount::factory()->create();

        $account = $this->action()->handle(Company::factory()->create(), $this->dto(['pixKey' => $existing->pix_key]));

        $this->assertSame($existing->pix_key, $account->pix_key);
    }

    public function testKeepsTheCurrentDefaultWhenSavingTheNewAccountFails(): void
    {
        $company = Company::factory()->create();
        $current = ReceivingAccount::factory()->for($company)->default()->create();

        try {
            $this->action()->handle($company, $this->dto(['pixKey' => str_repeat('a', 100), 'makeDefault' => true]));

            $this->fail('The account with an oversized key was saved.');
        } catch (QueryException) {
            $this->assertTrue($current->fresh()->is_default);
        }
    }

    /**
     * Build the action under test.
     */
    private function action(): CreateReceivingAccountAction
    {
        return app(CreateReceivingAccountAction::class);
    }

    /**
     * Build the DTO of a new account, overriding only what the test cares about.
     *
     * @param array<string, mixed> $overrides
     */
    private function dto(array $overrides = []): CreateReceivingAccountDto
    {
        return new CreateReceivingAccountDto(...[
            'name' => 'Conta principal',
            'pixKeyType' => PixKeyType::Random,
            'pixKey' => fake()->uuid(),
            'holderName' => 'Maria Silva',
            'city' => 'Recife',
            'makeDefault' => false,
            ...$overrides,
        ]);
    }
}
