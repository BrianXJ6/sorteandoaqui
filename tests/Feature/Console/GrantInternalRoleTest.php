<?php

namespace Tests\Feature\Console;

use App\Enums\Users\InternalRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GrantInternalRoleTest extends TestCase
{
    use RefreshDatabase;

    public function testGivesTheAdminRoleByDefault(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.com']);

        $this->artisan('user:grant-role', ['email' => 'admin@example.com'])
            ->expectsOutputToContain('O papel Admin foi dado a admin@example.com.')
            ->assertSuccessful();

        $this->assertTrue($user->fresh()->hasRole('admin'));
        $this->assertSame(['admin'], Role::query()->pluck('name')->all());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function internalRoles(): array
    {
        return [
            'admin' => ['admin'],
            'support' => ['support'],
            'seller' => ['seller'],
        ];
    }

    #[DataProvider('internalRoles')]
    public function testGivesAnyOfTheInternalRoles(string $role): void
    {
        $user = User::factory()->create(['email' => 'pessoa@example.com']);

        $this->artisan('user:grant-role', ['email' => 'pessoa@example.com', 'role' => $role])->assertSuccessful();

        $this->assertTrue($user->fresh()->hasRole($role));
        $this->assertSame([$role], $user->fresh()->getRoleNames()->all());
    }

    public function testCanBeRunAgainWithoutDuplicatingAnything(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.com']);
        $this->artisan('user:grant-role', ['email' => 'admin@example.com'])->assertSuccessful();

        $this->artisan('user:grant-role', ['email' => 'admin@example.com'])
            ->expectsOutputToContain('admin@example.com já tem o papel Admin.')
            ->assertSuccessful();

        $this->assertSame(1, Role::query()->count());
        $this->assertSame(['admin'], $user->fresh()->getRoleNames()->all());
    }

    public function testFindsTheUserWhateverTheCaseOfTheEmailTyped(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.com']);

        $this->artisan('user:grant-role', ['email' => '  ADMIN@Example.com '])->assertSuccessful();

        $this->assertTrue($user->fresh()->hasRole('admin'));
    }

    public function testFailsWhenThereIsNoUserWithThatEmail(): void
    {
        $this->artisan('user:grant-role', ['email' => 'ninguem@example.com'])
            ->expectsOutputToContain('Não existe usuário com o e-mail ninguem@example.com.')
            ->assertFailed();

        $this->assertSame(0, Role::query()->count());
    }

    public function testFailsForARoleThatDoesNotExistAndGivesNothing(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.com']);

        $this->artisan('user:grant-role', ['email' => 'admin@example.com', 'role' => 'dono'])
            ->expectsOutputToContain('O papel dono não existe. Os papéis são: admin, support, seller.')
            ->assertFailed();

        $this->assertSame([], $user->fresh()->getRoleNames()->all());
        $this->assertSame(0, Role::query()->count());
    }

    public function testGivesTheRoleOnlyToTheUserNamed(): void
    {
        $other = User::factory()->create();
        User::factory()->create(['email' => 'admin@example.com']);

        $this->artisan('user:grant-role', ['email' => 'admin@example.com'])->assertSuccessful();

        $this->assertFalse($other->fresh()->hasRole(InternalRole::Admin->value));
    }
}
