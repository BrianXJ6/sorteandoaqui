<?php

namespace Tests\Feature\Actions\Companies;

use App\Actions\Companies\InviteCollaboratorAction;
use App\Exceptions\Companies\AlreadyMember;
use App\Exceptions\Companies\TooManyMembers;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMember;
use App\Models\User;
use App\Notifications\Companies\CompanyInvitationSent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InviteCollaboratorActionTest extends TestCase
{
    use RefreshDatabase;

    public function testSavesAnInvitationForSevenDaysKeepingOnlyTheHashOfTheTokenAndSendsItByMail(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [$company, $owner] = $this->companyWithOwner();

        $invitation = $this->invite($company, $owner, '  Ana@Example.COM ');

        $fresh = $invitation->fresh();
        $this->assertSame('ana@example.com', $fresh->email);
        $this->assertSame($owner->id, $fresh->invited_by);
        $this->assertSame('2027-01-22 12:00:00', $fresh->expires_at->toDateTimeString());
        $this->assertNull($fresh->accepted_at);
        Notification::assertSentOnDemand(CompanyInvitationSent::class, function (CompanyInvitationSent $notification, array $channels, object $notifiable) use ($fresh, $company): bool {
            return $notifiable->routes['mail'] === 'ana@example.com'
                && $notification->company->is($company)
                && CompanyInvitation::hashOf($notification->token) === $fresh->token_hash
                && ! str_contains($fresh->token_hash, $notification->token);
        });
    }

    public function testSomeoneWhoIsAlreadyAMemberCannotBeInvitedEvenWithOtherCapitalLetters(): void
    {
        Notification::fake();
        [$company, $owner] = $this->companyWithOwner();
        $collaborator = CompanyMember::factory()->for($company)->create()->user;
        $collaborator->forceFill(['email' => 'Maria@Example.com'])->save();

        foreach ([$owner->email, 'maria@example.com', ' MARIA@EXAMPLE.COM '] as $email) {
            try {
                $this->invite($company, $owner, $email);
                $this->fail('A member was invited.');
            } catch (AlreadyMember $exception) {
                $this->assertSame('email', $exception->field());
            }
        }

        $this->assertSame(0, $company->invitations()->count());
        Notification::assertNothingSent();
    }

    public function testInvitingAgainAnOpenEmailReplacesTheTokenAndRenewsTheDeadline(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        [$company, $owner] = $this->companyWithOwner();
        $first = $this->invite($company, $owner, 'ana@example.com');
        $oldHash = $first->fresh()->token_hash;
        $this->travelTo(Carbon::parse('2027-01-18 12:00:00'));

        $second = $this->invite($company, $owner, 'ana@example.com');

        $this->assertTrue($second->is($first));
        $this->assertSame(1, $company->invitations()->count());
        $this->assertNotSame($oldHash, $second->fresh()->token_hash);
        $this->assertSame('2027-01-25 12:00:00', $second->fresh()->expires_at->toDateTimeString());
        Notification::assertSentOnDemandTimes(CompanyInvitationSent::class, 2);
    }

    public function testTheCompanyHasAtMostFivePeopleCountingTheOpenInvitations(): void
    {
        Notification::fake();
        [$company, $owner] = $this->companyWithOwner();
        CompanyMember::factory()->for($company)->create();
        CompanyMember::factory()->for($company)->create();
        $this->invite($company, $owner, 'a@example.com');
        $this->invite($company, $owner, 'b@example.com');

        try {
            $this->invite($company, $owner, 'c@example.com');
            $this->fail('A sixth person was invited.');
        } catch (TooManyMembers) {
            $this->assertSame(2, $company->invitations()->count());
        }
    }

    public function testExpiredAndAcceptedInvitationsDoNotCountAndAFullCompanyCanStillResend(): void
    {
        Notification::fake();
        [$company, $owner] = $this->companyWithOwner();
        CompanyMember::factory()->count(2)->for($company)->create();
        CompanyInvitation::factory()->for($company)->expired()->create();
        CompanyInvitation::factory()->for($company)->accepted()->create();
        $open = CompanyInvitation::factory()->for($company)->create(['email' => 'open@example.com']);

        $this->invite($company, $owner, 'new@example.com');
        $this->assertSame(2, $company->invitations()->whereNull('accepted_at')->where('expires_at', '>', now())->count());

        $this->assertTrue($this->invite($company, $owner, 'open@example.com')->is($open));
    }

    public function testTheInvitationsOfAnotherCompanyDoNotCount(): void
    {
        Notification::fake();
        [$company, $owner] = $this->companyWithOwner();
        CompanyInvitation::factory()->count(6)->for(Company::factory())->create();

        $this->assertNotNull($this->invite($company, $owner, 'ana@example.com')->id);
    }

    /**
     * Run the action under test.
     */
    private function invite(Company $company, User $inviter, string $email): CompanyInvitation
    {
        return app(InviteCollaboratorAction::class)->handle($company, $inviter, $email);
    }

    /**
     * Create a company and its owner.
     *
     * @return array{Company, User}
     */
    private function companyWithOwner(): array
    {
        $member = CompanyMember::factory()->owner()->create();

        return [$member->company, $member->user];
    }
}
