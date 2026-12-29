<?php

namespace Tests\Feature\Actions\Companies;

use App\Actions\Companies\ChangeCompanyStatusAction;
use App\DTOs\Companies\CompanyStatusChangeDto;
use App\Enums\Companies\CompanyStatus;
use App\Exceptions\Companies\CompanyStatusReasonRequired;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use App\Notifications\Companies\CompanyStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use OwenIt\Auditing\Models\Audit;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChangeCompanyStatusActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{CompanyStatus}>
     */
    public static function statusesThatNeedAReason(): array
    {
        return [
            'suspended' => [CompanyStatus::Suspended],
            'blocked' => [CompanyStatus::Blocked],
        ];
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function emptyReasons(): array
    {
        return [
            'none' => [null],
            'empty' => [''],
            'only spaces' => ['   '],
            'only a line break' => ["\n"],
        ];
    }

    #[DataProvider('statusesThatNeedAReason')]
    public function testChangesTheStatusAndKeepsTheReasonThatTheOrganizerReads(CompanyStatus $status): void
    {
        $company = Company::factory()->create();

        $result = $this->change($company, $status, 'Denúncias de compradores.');

        $this->assertTrue($result->is($company));
        $this->assertSame($status, $company->fresh()->status);
        $this->assertSame('Denúncias de compradores.', $company->fresh()->status_reason);
    }

    #[DataProvider('statusesThatNeedAReason')]
    public function testRefusesToSuspendOrBlockWithoutAReason(CompanyStatus $status): void
    {
        $company = Company::factory()->create();

        foreach (self::emptyReasons() as [$reason]) {
            try {
                $this->change($company, $status, $reason);

                $this->fail('A status without a reason was accepted.');
            } catch (CompanyStatusReasonRequired $exception) {
                $this->assertSame('reason', $exception->field());
            }
        }

        $this->assertSame(CompanyStatus::Active, $company->fresh()->status);
        $this->assertNull($company->fresh()->status_reason);
    }

    public function testTrimsTheReason(): void
    {
        $company = Company::factory()->create();

        $this->change($company, CompanyStatus::Suspended, "  Em análise.\n");

        $this->assertSame('Em análise.', $company->fresh()->status_reason);
    }

    public function testMakingTheAccountActiveAgainClearsTheReasonEvenIfOneIsSent(): void
    {
        $company = Company::factory()->suspended('Em análise.')->create();

        $this->change($company, CompanyStatus::Active, 'Voltou.');

        $this->assertSame(CompanyStatus::Active, $company->fresh()->status);
        $this->assertNull($company->fresh()->status_reason);
    }

    public function testActivatingWithoutAReasonIsFine(): void
    {
        $company = Company::factory()->blocked()->create();

        $this->change($company, CompanyStatus::Active, null);

        $this->assertTrue($company->fresh()->canOperate());
    }

    public function testMovesFromSuspendedToBlockedWithTheNewReason(): void
    {
        $company = Company::factory()->suspended('Em análise.')->create();

        $this->change($company, CompanyStatus::Blocked, 'Fraude comprovada.');

        $this->assertSame(CompanyStatus::Blocked, $company->fresh()->status);
        $this->assertSame('Fraude comprovada.', $company->fresh()->status_reason);
    }

    public function testOnlyTouchesTheAccountThatWasChanged(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();

        $this->change($company, CompanyStatus::Suspended, 'Em análise.');

        $this->assertSame(CompanyStatus::Active, $other->fresh()->status);
        $this->assertNull($other->fresh()->status_reason);
    }

    public function testRecordsWhoChangedTheStatusAndWhatChanged(): void
    {
        config(['audit.console' => true]);
        $admin = User::factory()->create();
        $company = Company::factory()->create();

        $this->actingAs($admin);
        $this->change($company, CompanyStatus::Suspended, 'Em análise.');

        $audit = Audit::query()->where('auditable_id', $company->id)->firstOrFail();
        $this->assertSame('updated', $audit->event);
        $this->assertSame($admin->id, $audit->user_id);
        $this->assertSame('active', $audit->old_values['status']);
        $this->assertSame('suspended', $audit->new_values['status']);
        $this->assertSame('Em análise.', $audit->new_values['status_reason']);
    }

    public function testAskingForWhatTheAccountAlreadyHasChangesAndRecordsNothing(): void
    {
        config(['audit.console' => true]);
        $company = Company::factory()->suspended('Em análise.')->create();
        $before = Audit::query()->count();

        $this->change($company, CompanyStatus::Suspended, 'Em análise.');
        $this->change($company, CompanyStatus::Suspended, '  Em análise.  ');

        $this->assertSame($before, Audit::query()->count());
    }

    public function testEveryPersonOfTheCompanyIsToldAboutTheChangeWithItsStatusAndReason(): void
    {
        Notification::fake();
        $company = Company::factory()->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;
        $collaborator = CompanyMember::factory()->for($company)->create()->user;
        $stranger = CompanyMember::factory()->create()->user;

        $this->change($company, CompanyStatus::Suspended, 'Denúncias de compradores.');

        foreach ([$owner, $collaborator] as $member) {
            Notification::assertSentTo($member, CompanyStatusChanged::class, fn (CompanyStatusChanged $notification): bool => $notification->status === CompanyStatus::Suspended
                && $notification->reason === 'Denúncias de compradores.');
        }
        Notification::assertNotSentTo($stranger, CompanyStatusChanged::class);
        Notification::assertSentTimes(CompanyStatusChanged::class, 2);
    }

    public function testAReactivationIsAnnouncedWithoutAReason(): void
    {
        Notification::fake();
        $company = Company::factory()->suspended('Em análise.')->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;

        $this->change($company, CompanyStatus::Active, 'ignorado');

        Notification::assertSentTo($owner, CompanyStatusChanged::class, fn (CompanyStatusChanged $notification): bool => $notification->status === CompanyStatus::Active && $notification->reason === null);
    }

    public function testNobodyIsToldWhenNothingChanged(): void
    {
        Notification::fake();
        $company = Company::factory()->suspended('Em análise.')->create();
        CompanyMember::factory()->owner()->for($company)->create();

        $this->change($company, CompanyStatus::Suspended, 'Em análise.');
        $this->change($company, CompanyStatus::Suspended, '  Em análise.  ');

        Notification::assertNothingSent();
    }

    public function testChangingOnlyTheReasonIsAChangeAndTellsThemAgain(): void
    {
        Notification::fake();
        $company = Company::factory()->suspended('Em análise.')->create();
        CompanyMember::factory()->owner()->for($company)->create();

        $this->change($company, CompanyStatus::Suspended, 'Confirmado após análise.');

        Notification::assertSentTimes(CompanyStatusChanged::class, 1);
    }

    public function testARefusedChangeTellsNobody(): void
    {
        Notification::fake();
        $company = Company::factory()->create();
        CompanyMember::factory()->owner()->for($company)->create();

        try {
            $this->change($company, CompanyStatus::Suspended, '   ');
        } catch (CompanyStatusReasonRequired) {
        }

        Notification::assertNothingSent();
    }

    public function testDecidesFromTheCurrentStateAndNotFromAStaleCopy(): void
    {
        config(['audit.console' => true]);
        $company = Company::factory()->create();
        $stale = Company::query()->findOrFail($company->id);
        Company::query()->whereKey($company->id)->update(['status' => 'suspended', 'status_reason' => 'Em análise.']);
        $before = Audit::query()->count();

        $this->change($stale, CompanyStatus::Suspended, 'Em análise.');

        $this->assertSame($before, Audit::query()->count());
        $this->assertSame(CompanyStatus::Suspended, $company->fresh()->status);
    }

    public function testChangingTheNameOfTheAccountIsNotAuditedAsAStatusChange(): void
    {
        config(['audit.console' => true]);
        $company = Company::factory()->create();

        $company->update(['name' => 'Outro nome']);

        $this->assertSame(0, Audit::query()->where('auditable_id', $company->id)->count());
    }

    /**
     * Change the status with the action under test.
     */
    private function change(Company $company, CompanyStatus $status, ?string $reason): Company
    {
        return app(ChangeCompanyStatusAction::class)->handle($company, new CompanyStatusChangeDto($status, $reason));
    }
}
