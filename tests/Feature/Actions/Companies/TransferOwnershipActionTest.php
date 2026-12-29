<?php

namespace Tests\Feature\Actions\Companies;

use App\Actions\Companies\TransferOwnershipAction;
use App\Enums\Companies\CompanyRole;
use App\Exceptions\Companies\NewOwnerHasTooManyCompanies;
use App\Exceptions\Companies\NewOwnerMustBeACollaborator;
use App\Exceptions\Companies\OnlyTheOwnerCanTransfer;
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

        $this->expectException(OnlyTheOwnerCanTransfer::class);

        app(TransferOwnershipAction::class)->handle($company, $collaborator, $other);
    }

    public function testNobodyReceivesItWhileAlreadyOwningTheMaximumOfCompanies(): void
    {
        Notification::fake();
        [$company, $owner, $collaborator] = $this->company();
        CompanyMember::factory()->owner()->for($collaborator)->count(Company::MAX_OWNED_PER_PERSON)->create();

        try {
            app(TransferOwnershipAction::class)->handle($company, $owner, $collaborator);
            $this->fail('A person went over the limit of companies through a transfer.');
        } catch (NewOwnerHasTooManyCompanies $exception) {
            $this->assertSame('member', $exception->field());
            $this->assertStringContainsString((string) Company::MAX_OWNED_PER_PERSON, $exception->getMessage());
        }

        $this->assertTrue($company->isOwnedBy($owner));
        $this->assertFalse($company->isOwnedBy($collaborator));
        Notification::assertNothingSent();
    }

    public function testReceivesItWhileOwningOneLessThanTheMaximum(): void
    {
        Notification::fake();
        [$company, $owner, $collaborator] = $this->company();
        CompanyMember::factory()->owner()->for($collaborator)->count(Company::MAX_OWNED_PER_PERSON - 1)->create();

        app(TransferOwnershipAction::class)->handle($company, $owner, $collaborator);

        $this->assertTrue($company->isOwnedBy($collaborator));
    }

    public function testCompaniesWhereThePersonIsOnlyACollaboratorDoNotCountTowardsTheLimit(): void
    {
        Notification::fake();
        [$company, $owner, $collaborator] = $this->company();
        CompanyMember::factory()->for($collaborator)->count(Company::MAX_OWNED_PER_PERSON + 2)->create();

        app(TransferOwnershipAction::class)->handle($company, $owner, $collaborator);

        $this->assertTrue($company->isOwnedBy($collaborator));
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
