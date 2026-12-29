<?php

namespace Tests\Feature\Services\Audit;

use App\Models\Company;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function testRecordsAnEventOfItsOwnWithWhoDidItAndTheValuesBeforeAndAfter(): void
    {
        config(['audit.console' => true]);
        $person = User::factory()->create();
        $company = Company::factory()->create();
        $this->actingAs($person);

        app(AuditTrail::class)->record($company, 'something_happened', ['a' => 1], ['a' => 2]);

        $audit = Audit::query()->sole();
        $this->assertSame('something_happened', $audit->event);
        $this->assertSame([$company->getMorphClass(), $company->id], [$audit->auditable_type, $audit->auditable_id]);
        $this->assertSame($person->id, $audit->user_id);
        $this->assertSame(['a' => 1], $audit->old_values);
        $this->assertSame(['a' => 2], $audit->new_values);
    }

    public function testHasNoAuthorWhenTheSystemDoesIt(): void
    {
        config(['audit.console' => true]);

        app(AuditTrail::class)->record(Company::factory()->create(), 'something_happened', [], ['a' => 2]);

        $this->assertNull(Audit::query()->sole()->user_id);
    }

    public function testTheModelGoesBackToItsNormalStateSoNothingIsRecordedTwice(): void
    {
        config(['audit.console' => true]);
        $company = Company::factory()->create();

        app(AuditTrail::class)->record($company, 'first_event', ['a' => 1], ['a' => 2]);
        app(AuditTrail::class)->record($company, 'second_event', ['b' => 1], ['b' => 2]);

        $this->assertSame(['first_event', 'second_event'], Audit::query()->orderBy('id')->pluck('event')->all());
        $this->assertSame(['b' => 2], Audit::query()->where('event', 'second_event')->sole()->new_values);
        $this->assertFalse($company->isCustomEvent);
        $this->assertNull($company->auditCustomNew);
    }
}
