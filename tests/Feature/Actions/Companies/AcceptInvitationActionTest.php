<?php

namespace Tests\Feature\Actions\Companies;

use App\Actions\Companies\AcceptInvitationAction;
use App\Enums\Companies\CompanyRole;
use App\Exceptions\Companies\EmailNotVerified;
use App\Exceptions\Companies\InvitationForAnotherEmail;
use App\Exceptions\Companies\InvitationNotUsable;
use App\Exceptions\Companies\TooManyMembers;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMember;
use App\Models\User;
use App\Notifications\Companies\CompanyMemberJoined;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AcceptInvitationActionTest extends TestCase
{
    use RefreshDatabase;

    public function testTheInvitedPersonBecomesACollaboratorAndTheInvitationIsClosed(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $invitation = CompanyInvitation::factory()->create(['email' => 'ana@example.com']);
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $company = $this->accept($invitation, $user);

        $this->assertTrue($company->is($invitation->company));
        $this->assertSame(CompanyRole::Collaborator, $company->members()->whereKey($user->id)->first()->pivot->role);
        $this->assertSame('2027-01-15 12:00:00', $invitation->fresh()->accepted_at->toDateTimeString());
    }

    public function testTheOwnerIsToldWhoJoinedAndNobodyElseIs(): void
    {
        Notification::fake();
        $invitation = CompanyInvitation::factory()->create(['email' => 'ana@example.com']);
        $owner = CompanyMember::factory()->owner()->for($invitation->company)->create()->user;
        $other = CompanyMember::factory()->for($invitation->company)->create()->user;
        $user = User::factory()->create(['email' => 'ana@example.com', 'name' => 'Ana Souza']);

        $this->accept($invitation, $user);

        Notification::assertSentTo($owner, CompanyMemberJoined::class, fn (CompanyMemberJoined $notification): bool => $notification->memberEmail === 'ana@example.com' && $notification->company->is($invitation->company));
        Notification::assertNotSentTo($other, CompanyMemberJoined::class);
        Notification::assertNotSentTo($user, CompanyMemberJoined::class);
        Notification::assertSentTimes(CompanyMemberJoined::class, 1);
    }

    public function testTheNameThatThePersonChoseNeverReachesTheMailToTheOwner(): void
    {
        Notification::fake();
        $invitation = CompanyInvitation::factory()->create(['email' => 'ana@example.com']);
        $owner = CompanyMember::factory()->owner()->for($invitation->company)->create()->user;
        $user = User::factory()->create(['email' => 'ana@example.com', 'name' => "Veja www.golpe.example/conta [x](https://golpe.example)\n\n# Urgente"]);

        $this->accept($invitation, $user);

        Notification::assertSentTo($owner, CompanyMemberJoined::class, function (CompanyMemberJoined $notification) use ($user): bool {
            $text = json_encode((array) $notification->toMail($notification)->introLines).$notification->toMail($notification)->subject;

            return ! str_contains($text, 'golpe') && ! str_contains($text, 'Urgente') && ! str_contains($text, $user->name);
        });
    }

    public function testTheMailNamesTheAddressThatTheOwnerTypedEvenWhenTheAccountWritesItDifferently(): void
    {
        Notification::fake();
        $invitation = CompanyInvitation::factory()->create(['email' => 'ana@example.com']);
        $owner = CompanyMember::factory()->owner()->for($invitation->company)->create()->user;
        $user = User::factory()->create(['email' => 'Ana@Example.com']);

        $this->accept($invitation, $user);

        Notification::assertSentTo($owner, CompanyMemberJoined::class, fn (CompanyMemberJoined $notification): bool => $notification->memberEmail === 'ana@example.com');
    }

    public function testNobodyIsToldWhenThePersonWasAlreadyAMember(): void
    {
        Notification::fake();
        $invitation = CompanyInvitation::factory()->create(['email' => 'ana@example.com']);
        CompanyMember::factory()->owner()->for($invitation->company)->create();
        $user = User::factory()->create(['email' => 'ana@example.com']);
        CompanyMember::factory()->for($invitation->company)->for($user)->create();

        $this->accept($invitation, $user);

        Notification::assertNothingSent();
    }

    public function testNobodyIsToldWhenTheInvitationIsRefused(): void
    {
        Notification::fake();
        $invitation = CompanyInvitation::factory()->create(['email' => 'ana@example.com', 'accepted_at' => now()]);
        CompanyMember::factory()->owner()->for($invitation->company)->create();
        $user = User::factory()->create(['email' => 'ana@example.com']);

        try {
            $this->accept($invitation, $user);
            $this->fail('A used invitation was accepted.');
        } catch (InvitationNotUsable) {
            Notification::assertNothingSent();
        }
    }

    public function testTheEmailIsComparedWithoutCaringAboutCapitalLetters(): void
    {
        $invitation = CompanyInvitation::factory()->create(['email' => 'ana@example.com']);
        $user = User::factory()->create(['email' => 'Ana@Example.com']);

        $this->accept($invitation, $user);

        $this->assertTrue($invitation->company->hasMember($user));
    }

    public function testAnotherAccountCannotUseTheLink(): void
    {
        $invitation = CompanyInvitation::factory()->create(['email' => 'ana@example.com']);
        $stranger = User::factory()->create();

        try {
            $this->accept($invitation, $stranger);
            $this->fail('Another account accepted the invitation.');
        } catch (InvitationForAnotherEmail $exception) {
            $this->assertSame('invitation', $exception->field());
        }

        $this->assertFalse($invitation->company->hasMember($stranger));
        $this->assertNull($invitation->fresh()->accepted_at);
    }

    public function testTheEmailMustBeConfirmed(): void
    {
        $invitation = CompanyInvitation::factory()->create(['email' => 'ana@example.com']);
        $user = User::factory()->unverified()->create(['email' => 'ana@example.com']);

        $this->expectException(EmailNotVerified::class);

        $this->accept($invitation, $user);
    }

    public function testAnExpiredOrUsedInvitationIsRefused(): void
    {
        foreach ([CompanyInvitation::factory()->expired(), CompanyInvitation::factory()->accepted()] as $index => $factory) {
            $invitation = $factory->create(['email' => "ana{$index}@example.com"]);
            $user = User::factory()->create(['email' => "ana{$index}@example.com"]);

            try {
                $this->accept($invitation, $user);
                $this->fail('A closed invitation was accepted.');
            } catch (InvitationNotUsable) {
                $this->assertFalse($invitation->company->hasMember($user));
            }
        }
    }

    public function testAcceptingTwiceDoesNotAddThePersonTwice(): void
    {
        $invitation = CompanyInvitation::factory()->create(['email' => 'ana@example.com']);
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $this->accept($invitation, $user);

        try {
            $this->accept($invitation, $user);
            $this->fail('The invitation was used twice.');
        } catch (InvitationNotUsable) {
            $this->assertSame(1, $invitation->company->members()->whereKey($user->id)->count());
        }
    }

    public function testAMemberWhoAcceptsKeepsTheirRoleAndOnlyClosesTheInvitation(): void
    {
        $owner = CompanyMember::factory()->owner()->create();
        $invitation = CompanyInvitation::factory()->for($owner->company)->create(['email' => $owner->user->email]);

        $this->accept($invitation, $owner->user);

        $this->assertSame(CompanyRole::Owner, $owner->company->members()->whereKey($owner->user->id)->first()->pivot->role);
        $this->assertSame(1, $owner->company->members()->count());
        $this->assertNotNull($invitation->fresh()->accepted_at);
    }

    public function testTheLimitOfPeopleAlsoHoldsWhenAccepting(): void
    {
        $company = Company::factory()->create();
        CompanyMember::factory()->count(5)->for($company)->create();
        $invitation = CompanyInvitation::factory()->for($company)->create(['email' => 'ana@example.com']);
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->expectException(TooManyMembers::class);

        $this->accept($invitation, $user);
    }

    /**
     * Run the action under test.
     */
    private function accept(CompanyInvitation $invitation, User $user): Company
    {
        return app(AcceptInvitationAction::class)->handle($invitation, $user);
    }
}
