<?php

namespace Tests\Feature\Actions\Companies;

use App\Actions\Companies\LeaveCompanyAction;
use App\Exceptions\Companies\CannotRemoveMember;
use App\Exceptions\Companies\OwnerCannotLeave;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveCompanyActionTest extends TestCase
{
    use RefreshDatabase;

    public function testACollaboratorLeavesAndForgetsTheCompanyTheyWereOpening(): void
    {
        $collaborator = CompanyMember::factory()->create();
        $collaborator->user->forceFill(['last_company_id' => $collaborator->company_id])->save();

        app(LeaveCompanyAction::class)->handle($collaborator->company, $collaborator->user);

        $this->assertFalse($collaborator->company->hasMember($collaborator->user));
        $this->assertNull($collaborator->user->fresh()->last_company_id);
    }

    public function testTheOwnerCannotLeave(): void
    {
        $owner = CompanyMember::factory()->owner()->create();

        try {
            app(LeaveCompanyAction::class)->handle($owner->company, $owner->user);
            $this->fail('The owner left.');
        } catch (OwnerCannotLeave $exception) {
            $this->assertSame('company', $exception->field());
            $this->assertTrue($owner->company->hasMember($owner->user));
        }
    }

    public function testSomeoneWhoDoesNotBelongCannotLeaveWhatIsNotTheirs(): void
    {
        $company = CompanyMember::factory()->owner()->create()->company;

        $this->expectException(CannotRemoveMember::class);

        app(LeaveCompanyAction::class)->handle($company, User::factory()->create());
    }

    public function testLeavingOneCompanyKeepsTheOthers(): void
    {
        $first = CompanyMember::factory()->create();
        $second = CompanyMember::factory()->for($first->user)->create();

        app(LeaveCompanyAction::class)->handle($first->company, $first->user);

        $this->assertTrue($second->company->hasMember($first->user));
    }
}
