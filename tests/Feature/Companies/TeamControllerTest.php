<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMember;
use App\Models\User;
use App\Notifications\Companies\CompanyInvitationSent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeamControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testTheOwnerSeesThePeopleAndTheOpenInvitations(): void
    {
        [$owner, $company] = $this->owner();
        $collaborator = CompanyMember::factory()->for($company)->create();
        $open = CompanyInvitation::factory()->for($company)->create(['email' => 'ana@example.com']);
        CompanyInvitation::factory()->for($company)->accepted()->create();
        CompanyInvitation::factory()->for(Company::factory())->create();

        $this->actingAs($owner)
            ->get(route('company.team.index', $company))
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/team')
                ->where('limit', 5)
                ->has('members', 2)
                ->where('members.0.email', $owner->email)->where('members.0.is_owner', true)
                ->where('members.1.id', $collaborator->user_id)->where('members.1.is_owner', false)
                ->has('invitations', 1)
                ->where('invitations.0.id', $open->id)->where('invitations.0.expired', false));
    }

    public function testTheTokenOfAnInvitationNeverReachesTheScreen(): void
    {
        [$owner, $company] = $this->owner();
        $invitation = CompanyInvitation::factory()->for($company)->create();

        $response = $this->actingAs($owner)->get(route('company.team.index', $company));

        $this->assertStringNotContainsString($invitation->token_hash, $response->getContent());
    }

    public function testACollaboratorCannotSeeOrChangeTheTeam(): void
    {
        $collaborator = CompanyMember::factory()->create();
        $invitation = CompanyInvitation::factory()->for($collaborator->company)->create();
        $other = CompanyMember::factory()->for($collaborator->company)->create();

        $this->actingAs($collaborator->user)->get(route('company.team.index', $collaborator->company))->assertForbidden();
        $this->actingAs($collaborator->user)->post(route('company.team.invite', $collaborator->company), ['email' => 'x@example.com'])->assertForbidden();
        $this->actingAs($collaborator->user)->delete(route('company.team.revoke', [$collaborator->company, $invitation]))->assertForbidden();
        $this->actingAs($collaborator->user)->delete(route('company.team.remove', [$collaborator->company, $other->user]))->assertForbidden();

        $this->assertSame(1, $collaborator->company->invitations()->count());
        $this->assertTrue($collaborator->company->hasMember($other->user));
    }

    public function testInvitesAndGoesBackToTheList(): void
    {
        Notification::fake();
        [$owner, $company] = $this->owner();

        $this->actingAs($owner)
            ->post(route('company.team.invite', $company), ['email' => 'ana@example.com'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('company.team.index', $company));

        $this->assertSame(1, $company->invitations()->count());
        Notification::assertSentOnDemandTimes(CompanyInvitationSent::class, 1);
    }

    public function testRefusesAMissingOrBadEmailAndExplainsTheRules(): void
    {
        Notification::fake();
        [$owner, $company] = $this->owner();
        $collaborator = CompanyMember::factory()->for($company)->create();
        $url = route('company.team.invite', $company);

        $this->actingAs($owner)->post($url, [])->assertSessionHasErrors('email');
        $this->actingAs($owner)->post($url, ['email' => 'nao-e-email'])->assertSessionHasErrors('email');
        $this->actingAs($owner)->post($url, ['email' => $collaborator->user->email])->assertSessionHasErrors(['email' => 'Esta pessoa já faz parte da empresa.']);

        $this->assertSame(0, $company->invitations()->count());
        Notification::assertNothingSent();
    }

    public function testExplainsWhenTheCompanyIsFull(): void
    {
        Notification::fake();
        [$owner, $company] = $this->owner();
        CompanyMember::factory()->count(4)->for($company)->create();

        $this->actingAs($owner)
            ->post(route('company.team.invite', $company), ['email' => 'ana@example.com'])
            ->assertSessionHasErrors(['email' => 'A empresa já tem o máximo de 5 pessoas, contando os convites em aberto.']);
    }

    public function testCancelsAnInvitationOfTheCompany(): void
    {
        [$owner, $company] = $this->owner();
        $invitation = CompanyInvitation::factory()->for($company)->create();

        $this->actingAs($owner)
            ->delete(route('company.team.revoke', [$company, $invitation]))
            ->assertRedirect(route('company.team.index', $company));

        $this->assertDatabaseMissing('company_invitations', ['id' => $invitation->id]);
    }

    public function testCannotCancelTheInvitationOfAnotherCompany(): void
    {
        [$owner, $company] = $this->owner();
        $foreign = CompanyInvitation::factory()->create();

        $this->actingAs($owner)->delete(route('company.team.revoke', [$company, $foreign]))->assertNotFound();

        $this->assertDatabaseHas('company_invitations', ['id' => $foreign->id]);
    }

    public function testRemovesACollaborator(): void
    {
        [$owner, $company] = $this->owner();
        $collaborator = CompanyMember::factory()->for($company)->create();

        $this->actingAs($owner)
            ->delete(route('company.team.remove', [$company, $collaborator->user]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('company.team.index', $company));

        $this->assertFalse($company->hasMember($collaborator->user));
    }

    public function testCannotRemoveTheOwner(): void
    {
        [$owner, $company] = $this->owner();

        $this->actingAs($owner)->delete(route('company.team.remove', [$company, $owner]))->assertSessionHasErrors(['member' => 'O dono da empresa não pode ser removido, e só dá para remover quem é colaborador dela.']);

        $this->assertTrue($company->hasMember($owner));
    }

    public function testSomeoneWhoIsNotOfTheCompanyIsNotFoundSoTheOwnerCannotProbeWhoHasAnAccount(): void
    {
        [$owner, $company] = $this->owner();
        $elsewhere = CompanyMember::factory()->create();
        $nobody = User::factory()->create();

        $this->actingAs($owner)->delete(route('company.team.remove', [$company, $elsewhere->user]))->assertNotFound();
        $this->actingAs($owner)->delete(route('company.team.remove', [$company, $nobody]))->assertNotFound();
        $this->actingAs($owner)->delete(route('company.team.remove', [$company, 999999]))->assertNotFound();

        $this->assertTrue($elsewhere->company->hasMember($elsewhere->user));
    }

    public function testSendsAGuestToTheLoginAndHidesTheCompanyFromAStranger(): void
    {
        [, $company] = $this->owner();

        $this->get(route('company.team.index', $company))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('company.team.index', $company))->assertNotFound();
    }

    public function testTheDashboardOffersTheTeamOnlyToTheOwner(): void
    {
        [$owner, $company] = $this->owner();
        $collaborator = CompanyMember::factory()->for($company)->create();

        $this->actingAs($owner)->get(route('company.dashboard', $company))->assertInertia(fn (Assert $page) => $page->where('canManageTeam', true));
        $this->actingAs($collaborator->user)->get(route('company.dashboard', $company))->assertInertia(fn (Assert $page) => $page->where('canManageTeam', false));
    }

    /**
     * Create the owner of a new company.
     *
     * @return array{User, Company}
     */
    private function owner(): array
    {
        $member = CompanyMember::factory()->owner()->create();

        return [$member->user, $member->company];
    }
}
