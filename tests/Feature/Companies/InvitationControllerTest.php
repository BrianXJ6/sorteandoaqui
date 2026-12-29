<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InvitationControllerTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'token-do-convite-1234567890-abcdefghijkl';

    public function testShowsTheInvitationToTheInvitedAccount(): void
    {
        $invitation = $this->invitation('ana@example.com');
        $company = Company::query()->findOrFail($invitation->company_id);
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs($user)
            ->get(route('invitations.show', self::TOKEN))
            ->assertInertia(fn (Assert $page) => $page
                ->component('invitations/show')
                ->where('company', $company->name)
                ->where('email', 'ana@example.com')
                ->where('usable', true)
                ->where('for_this_account', true));
    }

    public function testTellsAnotherAccountThatTheInvitationIsForAnotherEmail(): void
    {
        $this->invitation('ana@example.com');

        $this->actingAs(User::factory()->create())
            ->get(route('invitations.show', self::TOKEN))
            ->assertInertia(fn (Assert $page) => $page->where('usable', true)->where('for_this_account', false));
    }

    public function testTellsWhenTheInvitationIsNotUsableAnymore(): void
    {
        CompanyInvitation::factory()->withToken(self::TOKEN)->expired()->create(['email' => 'ana@example.com']);

        $this->actingAs(User::factory()->create(['email' => 'ana@example.com']))
            ->get(route('invitations.show', self::TOKEN))
            ->assertInertia(fn (Assert $page) => $page->where('usable', false));
    }

    public function testATokenThatOpensNothingIsNotFound(): void
    {
        $this->actingAs(User::factory()->create())->get(route('invitations.show', 'qualquer-coisa'))->assertNotFound();
        $this->actingAs(User::factory()->create())->post(route('invitations.accept', 'qualquer-coisa'))->assertNotFound();
    }

    public function testAGuestIsSentToTheLoginAndNothingIsRevealed(): void
    {
        $this->invitation('ana@example.com');

        $this->get(route('invitations.show', self::TOKEN))->assertRedirect(route('login'));
        $this->post(route('invitations.accept', self::TOKEN))->assertRedirect(route('login'));
    }

    public function testAcceptingMakesTheCollaboratorAndOpensTheCompany(): void
    {
        $invitation = $this->invitation('ana@example.com');
        $company = Company::query()->findOrFail($invitation->company_id);
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs($user)
            ->post(route('invitations.accept', self::TOKEN))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('company.dashboard', $company));

        $this->assertTrue($company->hasMember($user));
        $this->assertFalse($company->isOwnedBy($user));
        $this->actingAs($user)->get(route('company.dashboard', $company))->assertOk();
    }

    public function testACollaboratorOpensTheRafflesButNotTheTeamNorTheReceivingAccounts(): void
    {
        $invitation = $this->invitation('ana@example.com');
        $company = Company::query()->findOrFail($invitation->company_id);
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $this->actingAs($user)->post(route('invitations.accept', self::TOKEN));

        $this->actingAs($user)->get(route('company.team.index', $company))->assertForbidden();
        $this->actingAs($user)->get(route('company.receiving-accounts.index', $company))->assertForbidden();
        $this->actingAs($user)->get(route('company.raffles.create', $company))->assertOk();
    }

    public function testAnotherAccountCannotAcceptAndNothingChanges(): void
    {
        $invitation = $this->invitation('ana@example.com');
        $company = Company::query()->findOrFail($invitation->company_id);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)
            ->post(route('invitations.accept', self::TOKEN))
            ->assertSessionHasErrors(['invitation' => 'Este convite foi enviado para outro e-mail. Entre com a conta desse e-mail para aceitar.']);

        $this->assertFalse($company->hasMember($stranger));
        $this->assertNull($invitation->fresh()->accepted_at);
    }

    public function testAnUsedInvitationExplainsItself(): void
    {
        CompanyInvitation::factory()->withToken(self::TOKEN)->accepted()->create(['email' => 'ana@example.com']);

        $this->actingAs(User::factory()->create(['email' => 'ana@example.com']))
            ->post(route('invitations.accept', self::TOKEN))
            ->assertSessionHasErrors(['invitation' => 'Este convite não vale mais: ele venceu, já foi usado ou foi cancelado. Peça um novo ao dono da empresa.']);
    }

    public function testThePageIsKeptOutOfSearchEnginesAndLimitedByTheRateLimiter(): void
    {
        $invitation = $this->invitation('ana@example.com');
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs($user)->get(route('invitations.show', self::TOKEN))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertContains('throttle:purchase-access', app('router')->getRoutes()->getByName('invitations.show')->gatherMiddleware());
        $this->assertNotNull($invitation->id);
    }

    /**
     * Create an invitation for the given e-mail that the fixed token opens.
     */
    private function invitation(string $email): CompanyInvitation
    {
        return CompanyInvitation::factory()->withToken(self::TOKEN)->create(['email' => $email]);
    }
}
