<?php

namespace Tests\Feature\Actions\Companies;

use App\Actions\Companies\TransferOwnershipAction;
use App\Enums\Companies\CompanyRole;
use App\Exceptions\Companies\NewOwnerMustBeACollaborator;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use App\Notifications\Companies\OwnershipTransferred;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TransferOwnershipActionTest extends TestCase
{
    use RefreshDatabase;

    public function testTheCollaboratorBecomesTheOwnerAndTheOwnerBecomesACollaborator(): void
    {
        Notification::fake();
        [$company, $owner, $collaborator] = $this->company();

        app(TransferOwnershipAction::class)->handle($company, $owner, $collaborator);

        $this->assertSame(CompanyRole::Owner, $this->roleOf($company, $collaborator));
        $this->assertSame(CompanyRole::Collaborator, $this->roleOf($company, $owner));
        $this->assertSame(1, $company->members()->wherePivot('role', CompanyRole::Owner)->count());
        $this->assertTrue($company->isOwnedBy($collaborator));
        $this->assertFalse($company->isOwnedBy($owner));
    }

    public function testTheNewOwnerIsToldAndNobodyElse(): void
    {
        Notification::fake();
        [$company, $owner, $collaborator] = $this->company();
        $other = CompanyMember::factory()->for($company)->create()->user;

        app(TransferOwnershipAction::class)->handle($company, $owner, $collaborator);

        Notification::assertSentTo($collaborator, OwnershipTransferred::class, fn (OwnershipTransferred $notification): bool => $notification->previousName === $owner->name);
        Notification::assertNotSentTo($owner, OwnershipTransferred::class);
        Notification::assertNotSentTo($other, OwnershipTransferred::class);
    }

    public function testOnlyACollaboratorOfThatCompanyCanReceiveIt(): void
    {
        Notification::fake();
        [$company, $owner] = $this->company();
        $elsewhere = CompanyMember::factory()->create()->user;
        $nobody = User::factory()->create();

        foreach ([$elsewhere, $nobody, $owner] as $candidate) {
            try {
                app(TransferOwnershipAction::class)->handle($company, $owner, $candidate);
                $this->fail('The ownership went to someone who is not a collaborator.');
            } catch (NewOwnerMustBeACollaborator $exception) {
                $this->assertSame('member', $exception->field());
            }
        }

        $this->assertTrue($company->isOwnedBy($owner));
        Notification::assertNothingSent();
    }

    public function testOnlyTheOwnerCanPassItOn(): void
    {
        Notification::fake();
        [$company, , $collaborator] = $this->company();
        $other = CompanyMember::factory()->for($company)->create()->user;

        $this->expectException(NewOwnerMustBeACollaborator::class);

        app(TransferOwnershipAction::class)->handle($company, $collaborator, $other);
    }

    public function testTheOtherCompaniesOfTheSamePeopleAreNotTouched(): void
    {
        Notification::fake();
        [$company, $owner, $collaborator] = $this->company();
        $otherCompany = CompanyMember::factory()->owner()->for($owner)->create()->company;

        app(TransferOwnershipAction::class)->handle($company, $owner, $collaborator);

        $this->assertTrue($otherCompany->isOwnedBy($owner));
    }

    /**
     * Get the role that a person has in a company.
     */
    private function roleOf(Company $company, User $user): CompanyRole
    {
        return $company->members()->whereKey($user->id)->firstOrFail()->pivot->role;
    }

    /**
     * Create a company with its owner and one collaborator.
     *
     * @return array{Company, User, User}
     */
    private function company(): array
    {
        $owner = CompanyMember::factory()->owner()->create();
        $collaborator = CompanyMember::factory()->for($owner->company)->create();

        return [$owner->company, $owner->user, $collaborator->user];
    }
}
