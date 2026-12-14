<?php

namespace Tests\Feature\Actions\Companies;

use App\Actions\Companies\CreatePersonalCompanyAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreatePersonalCompanyActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function slugCases(): array
    {
        return [
            'plain name' => ['Maria Silva', 'maria-silva'],
            'accented name' => ['José Ávila', 'jose-avila'],
            'name with no letters' => ['***', 'company'],
        ];
    }

    public function testCreatesTheCompanyNamedAfterTheUserWithTheUserAsOwner(): void
    {
        $user = User::factory()->create(['name' => 'Maria Silva']);

        $company = app(CreatePersonalCompanyAction::class)->handle($user);

        $this->assertSame('Maria Silva', $company->name);
        $this->assertDatabaseHas('company_members', [
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => 'owner',
        ]);
    }

    #[DataProvider('slugCases')]
    public function testBuildsTheSlugFromTheNameWithARandomSuffix(string $name, string $expectedPrefix): void
    {
        $user = User::factory()->create(['name' => $name]);

        $company = app(CreatePersonalCompanyAction::class)->handle($user);

        $this->assertMatchesRegularExpression('/^'.$expectedPrefix.'-[a-z0-9]{6}$/', $company->slug);
    }

    public function testGivesDifferentSlugsToUsersWithTheSameName(): void
    {
        $first = User::factory()->create(['name' => 'Maria Silva']);
        $second = User::factory()->create(['name' => 'Maria Silva']);

        $firstCompany = app(CreatePersonalCompanyAction::class)->handle($first);
        $secondCompany = app(CreatePersonalCompanyAction::class)->handle($second);

        $this->assertNotSame($firstCompany->slug, $secondCompany->slug);
    }
}
