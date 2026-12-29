<?php

namespace Tests\Feature\Actions\Companies;

use App\Actions\Companies\RevokeInvitationAction;
use App\Models\CompanyInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RevokeInvitationActionTest extends TestCase
{
    use RefreshDatabase;

    public function testCancelsAnInvitationThatWasNotAccepted(): void
    {
        $invitation = CompanyInvitation::factory()->create();

        app(RevokeInvitationAction::class)->handle($invitation);

        $this->assertDatabaseMissing('company_invitations', ['id' => $invitation->id]);
    }

    public function testCancelsAnExpiredOneToo(): void
    {
        $invitation = CompanyInvitation::factory()->expired()->create();

        app(RevokeInvitationAction::class)->handle($invitation);

        $this->assertDatabaseMissing('company_invitations', ['id' => $invitation->id]);
    }

    public function testAnAcceptedInvitationStaysAsTheRecordOfHowThePersonCameIn(): void
    {
        $invitation = CompanyInvitation::factory()->accepted()->create();

        app(RevokeInvitationAction::class)->handle($invitation);

        $this->assertDatabaseHas('company_invitations', ['id' => $invitation->id]);
    }
}
