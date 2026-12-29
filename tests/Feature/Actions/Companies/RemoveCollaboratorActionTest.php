<?php

namespace Tests\Feature\Actions\Companies;

use App\Actions\Companies\RemoveCollaboratorAction;
use App\Exceptions\Companies\CannotRemoveMember;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RemoveCollaboratorActionTest extends TestCase
{
    use RefreshDatabase;

    public function testTakesTheCollaboratorOutAndForgetsTheCompanyTheyWereOpening(): void
    {
        $collaborator = CompanyMember::factory()->create();
        $other = CompanyMember::factory()->for($collaborator->user)->create();
        $collaborator->user->forceFill(['last_company_id' => $collaborator->company_id])->save();

        $this->remove($collaborator->company, $collaborator->user);

        $this->assertFalse($collaborator->company->hasMember($collaborator->user));
        $this->assertNull($collaborator->user->fresh()->last_company_id);
        $this->assertTrue($other->company->hasMember($collaborator->user));
    }

    public function testKeepsTheLastCompanyWhenItWasAnotherOne(): void
    {
        $collaborator = CompanyMember::factory()->create();
        $other = CompanyMember::factory()->for($collaborator->user)->create();
        $collaborator->user->forceFill(['last_company_id' => $other->company_id])->save();

        $this->remove($collaborator->company, $collaborator->user);

        $this->assertSame($other->company_id, $collaborator->user->fresh()->last_company_id);
    }

    public function testTheOwnerCannotBeRemoved(): void
    {
        $owner = CompanyMember::factory()->owner()->create();

        try {
            $this->remove($owner->company, $owner->user);
            $this->fail('The owner was removed.');
        } catch (CannotRemoveMember $exception) {
            $this->assertSame('member', $exception->field());
            $this->assertTrue($owner->company->hasMember($owner->user));
        }
    }

    public function testNobodyIsTakenOutOfAnotherCompanyOrOutOfNowhere(): void
    {
        $company = CompanyMember::factory()->owner()->create()->company;
        $elsewhere = CompanyMember::factory()->create();

        foreach ([$elsewhere->user, User::factory()->create()] as $user) {
            try {
                $this->remove($company, $user);
                $this->fail('Someone who is not a collaborator was removed.');
            } catch (CannotRemoveMember) {
                $this->assertTrue($elsewhere->company->hasMember($elsewhere->user));
            }
        }
    }

    /**
     * Run the action under test.
     */
    private function remove(Company $company, User $member): void
    {
        app(RemoveCollaboratorAction::class)->handle($company, $member);
    }
}
