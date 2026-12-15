<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReceivingAccountControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function endpoints(): array
    {
        return [
            'list' => ['index'],
            'register' => ['store'],
            'make default' => ['default'],
            'delete' => ['destroy'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function endpointsWithAnAccountInTheUrl(): array
    {
        return [
            'make default' => ['default'],
            'delete' => ['destroy'],
        ];
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'missing name' => [['name' => ''], 'name'],
            'name too long' => [['name' => str_repeat('a', 61)], 'name'],
            'missing key type' => [['pix_key_type' => ''], 'pix_key_type'],
            'unknown key type' => [['pix_key_type' => 'passport'], 'pix_key_type'],
            'missing key' => [['pix_key' => ''], 'pix_key'],
            'cpf with a wrong check digit' => [['pix_key_type' => 'cpf', 'pix_key' => '52998224726'], 'pix_key'],
            'phone without the ninth digit' => [['pix_key_type' => 'phone', 'pix_key' => '(61) 81234-5678'], 'pix_key'],
            'email too long for the BR Code' => [
                ['pix_key_type' => 'email', 'pix_key' => str_repeat('a', 70).'@example.com'],
                'pix_key',
            ],
            'random key that is not one' => [['pix_key_type' => 'random', 'pix_key' => 'not-a-random-key'], 'pix_key'],
            'missing holder name' => [['holder_name' => ''], 'holder_name'],
            'holder name too long for the BR Code' => [['holder_name' => str_repeat('a', 26)], 'holder_name'],
            'holder name without letters' => [['holder_name' => '***'], 'holder_name'],
            'city too long for the BR Code' => [['city' => str_repeat('a', 16)], 'city'],
            'city without letters' => [['city' => '123'], 'city'],
        ];
    }

    public function testListsTheAccountsOfTheCompanyWithTheDefaultFirst(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $first = ReceivingAccount::factory()->for($company)->create(['name' => 'Conta antiga']);
        $default = ReceivingAccount::factory()->for($company)->default()->create(['name' => 'Conta padrão']);
        ReceivingAccount::factory()->create(['name' => 'Conta de outra empresa']);

        $this->actingAs($owner)
            ->get(route('company.receiving-accounts.index', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('receiving-accounts/index')
                ->where('company.slug', $company->slug)
                ->has('accounts', 2)
                ->where('accounts.0.id', $default->id)
                ->where('accounts.0.is_default', true)
                ->where('accounts.0.pix_key_type_label', 'Chave aleatória')
                ->where('accounts.1.id', $first->id)
                ->where('accounts.1.is_default', false));
    }

    public function testOffersTheKeyTypesWithTheirLabels(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->get(route('company.receiving-accounts.index', $company))
            ->assertInertia(fn (Assert $page) => $page
                ->has('pixKeyTypes', 5)
                ->where('pixKeyTypes.0', ['value' => 'cpf', 'label' => 'CPF'])
                ->where('pixKeyTypes.2', ['value' => 'phone', 'label' => 'Celular']));
    }

    public function testRegistersTheFirstAccountAsTheDefault(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->from('/origin')
            ->post(route('company.receiving-accounts.store', $company), $this->payload())
            ->assertRedirect('/origin');

        $this->assertDatabaseHas('receiving_accounts', [
            'company_id' => $company->id,
            'name' => 'Conta principal',
            'holder_name' => 'Maria Silva',
            'city' => 'Recife',
            'is_default' => true,
        ]);
    }

    public function testSavesThePixKeyWithoutThePunctuationItWasTypedWith(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        $this->actingAs($owner)->post(route('company.receiving-accounts.store', $company), $this->payload([
            'pix_key_type' => 'cpf',
            'pix_key' => '529.982.247-25',
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('receiving_accounts', [
            'company_id' => $company->id,
            'pix_key_type' => 'cpf',
            'pix_key' => '52998224725',
        ]);
    }

    public function testMovesTheDefaultWhenTheNewAccountAsksForIt(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $current = ReceivingAccount::factory()->for($company)->default()->create();

        $this->actingAs($owner)->post(route('company.receiving-accounts.store', $company), $this->payload([
            'make_default' => '1',
        ]))->assertSessionHasNoErrors();

        $this->assertFalse($current->fresh()->is_default);
        $this->assertSame(1, $company->receivingAccounts()->where('is_default', true)->count());
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputAndSavesNothing(array $overrides, string $field): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->post(route('company.receiving-accounts.store', $company), $this->payload($overrides))
            ->assertSessionHasErrors($field);

        $this->assertSame(0, $company->receivingAccounts()->count());
    }

    public function testExplainsWhichKeyTypeWasExpected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->post(route('company.receiving-accounts.store', $company), $this->payload([
                'pix_key_type' => 'cpf',
                'pix_key' => '52998224726',
            ]))
            ->assertSessionHasErrors(['pix_key' => 'Informe um CPF válido.']);
    }

    public function testShowsABrokenBusinessRuleAsAFormError(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $existing = ReceivingAccount::factory()->for($company)->default()->create();
        $payload = $this->payload(['pix_key' => $existing->pix_key]);

        $this->actingAs($owner)
            ->post(route('company.receiving-accounts.store', $company), $payload)
            ->assertSessionHasErrors(['pix_key' => 'Esta chave Pix já está cadastrada em uma das contas de recebimento.']);

        $this->actingAs($owner)
            ->postJson(route('company.receiving-accounts.store', $company), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pix_key');

        $this->assertSame(1, $company->receivingAccounts()->count());
    }

    public function testMakesAnAccountTheDefault(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $current = ReceivingAccount::factory()->for($company)->default()->create();
        $chosen = ReceivingAccount::factory()->for($company)->create();

        $this->actingAs($owner)
            ->patch(route('company.receiving-accounts.default', [$company, $chosen]))
            ->assertRedirect();

        $this->assertTrue($chosen->fresh()->is_default);
        $this->assertFalse($current->fresh()->is_default);
    }

    public function testDeletesAnAccountAndPromotesAnotherOneWhenItWasTheDefault(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $default = ReceivingAccount::factory()->for($company)->default()->create();
        $other = ReceivingAccount::factory()->for($company)->create();

        $this->actingAs($owner)
            ->delete(route('company.receiving-accounts.destroy', [$company, $default]))
            ->assertRedirect();

        $this->assertDatabaseMissing('receiving_accounts', ['id' => $default->id]);
        $this->assertTrue($other->fresh()->is_default);
    }

    #[DataProvider('endpoints')]
    public function testSendsAGuestToTheLogin(string $endpoint): void
    {
        [, $company] = $this->ownerWithCompany();
        $account = ReceivingAccount::factory()->for($company)->default()->create();

        $this->sendRequest($endpoint, $company, $account)->assertRedirect(route('login'));
    }

    #[DataProvider('endpoints')]
    public function testHidesTheCompanyFromAUserWhoDoesNotBelongToIt(string $endpoint): void
    {
        [, $company] = $this->ownerWithCompany();
        $account = ReceivingAccount::factory()->for($company)->default()->create();
        $stranger = User::factory()->create();

        $this->sendRequest($endpoint, $company, $account, $stranger)->assertNotFound();

        $this->assertDatabaseHas('receiving_accounts', ['id' => $account->id, 'is_default' => true]);
    }

    #[DataProvider('endpoints')]
    public function testForbidsACollaboratorFromChangingTheAccounts(string $endpoint): void
    {
        [, $company] = $this->ownerWithCompany();
        $account = ReceivingAccount::factory()->for($company)->default()->create();
        $collaborator = CompanyMember::factory()->for($company)->create()->user;

        $this->sendRequest($endpoint, $company, $account, $collaborator)->assertForbidden();

        $this->assertSame(1, $company->receivingAccounts()->count());
        $this->assertDatabaseHas('receiving_accounts', ['id' => $account->id, 'is_default' => true]);
    }

    #[DataProvider('endpointsWithAnAccountInTheUrl')]
    public function testDoesNotReachTheAccountsOfAnotherCompany(string $endpoint): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $foreign = ReceivingAccount::factory()->default()->create();

        $this->sendRequest($endpoint, $company, $foreign, $owner)->assertNotFound();

        $this->assertDatabaseHas('receiving_accounts', ['id' => $foreign->id, 'is_default' => true]);
    }

    /**
     * Create a user who owns a company.
     *
     * @return array{User, Company}
     */
    private function ownerWithCompany(): array
    {
        $member = CompanyMember::factory()->owner()->create();

        return [$member->user, $member->company];
    }

    /**
     * Build the input of a valid account, overriding only what the test cares about.
     *
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Conta principal',
            'pix_key_type' => 'random',
            'pix_key' => fake()->uuid(),
            'holder_name' => 'Maria Silva',
            'city' => 'Recife',
            ...$overrides,
        ];
    }

    /**
     * Call an endpoint as the given user, or as a guest when no user is given.
     */
    private function sendRequest(string $endpoint, Company $company, ReceivingAccount $account, ?User $user = null): TestResponse
    {
        if ($user !== null) {
            $this->actingAs($user);
        }

        return match ($endpoint) {
            'index' => $this->get(route('company.receiving-accounts.index', $company)),
            'store' => $this->post(route('company.receiving-accounts.store', $company), $this->payload()),
            'default' => $this->patch(route('company.receiving-accounts.default', [$company, $account])),
            'destroy' => $this->delete(route('company.receiving-accounts.destroy', [$company, $account])),
        };
    }
}
