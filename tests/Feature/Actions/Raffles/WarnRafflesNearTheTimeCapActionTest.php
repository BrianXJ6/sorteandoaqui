<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\WarnRafflesNearTheTimeCapAction;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Notifications\Raffles\RaffleNearTheTimeCap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WarnRafflesNearTheTimeCapActionTest extends TestCase
{
    use RefreshDatabase;

    public function testWarnsEveryoneWhoFollowsTheRaffleOnceItIsInTheLastThirtyDays(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        [$owner, $collaborator, $raffle] = $this->companyWithRaffle('2027-01-15 10:00:00');

        $warned = $this->warn();

        $this->assertSame(1, $warned);
        Notification::assertSentToTimes($owner, RaffleNearTheTimeCap::class, 1);
        Notification::assertSentToTimes($collaborator, RaffleNearTheTimeCap::class, 1);
        $this->assertSame('2027-07-01 12:00:00', $raffle->fresh()->time_cap_warned_at->toDateTimeString());
    }

    public function testWarnsOnlyOnce(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        [$owner] = $this->companyWithRaffle('2027-01-15 10:00:00');
        $this->warn();
        $this->travelTo(Carbon::parse('2027-07-02 12:00:00'));

        $this->assertSame(0, $this->warn());

        Notification::assertSentToTimes($owner, RaffleNearTheTimeCap::class, 1);
    }

    public function testDoesNotWarnBeforeTheLastThirtyDays(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $this->companyWithRaffle('2027-01-31 12:00:01');

        $this->assertSame(0, $this->warn());

        Notification::assertNothingSent();
    }

    public function testWarnsExactlyThirtyDaysBeforeTheLimit(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $this->companyWithRaffle('2027-01-31 12:00:00');

        $this->assertSame(1, $this->warn());
    }

    public function testDoesNotWarnARaffleThatAlreadyPassedTheLimitBecauseTheCancellationTakesIt(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $this->companyWithRaffle('2027-01-01 12:00:00');

        $this->assertSame(0, $this->warn());

        Notification::assertNothingSent();
    }

    public function testOnlyWarnsARaffleThatIsOnSale(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $published = Carbon::parse('2027-01-15 10:00:00');
        Raffle::factory()->closed()->create(['published_at' => $published]);
        Raffle::factory()->cancelled()->create(['published_at' => $published]);
        Raffle::factory()->create(['published_at' => $published]);

        $this->assertSame(0, $this->warn());

        Notification::assertNothingSent();
    }

    public function testDoesNotWarnAnAccountThatCannotOperateAndWarnsItWhenItCanAgain(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $company = Company::factory()->suspended()->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;
        Raffle::factory()->active()->for($company)->create(['published_at' => Carbon::parse('2027-01-15 10:00:00')]);

        $this->assertSame(0, $this->warn());
        Notification::assertNothingSent();

        Company::query()->whereKey($company->id)->update(['status' => 'active', 'status_reason' => null]);

        $this->assertSame(1, $this->warn());
        Notification::assertSentTo($owner, RaffleNearTheTimeCap::class);
    }

    public function testCountsTheRaffleOfEachAccountOnce(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $this->companyWithRaffle('2027-01-15 10:00:00');
        $this->companyWithRaffle('2027-01-20 10:00:00');
        $this->companyWithRaffle('2027-03-01 10:00:00');

        $this->assertSame(2, $this->warn());
    }

    /**
     * Create an account with an owner, a collaborator and a raffle published at the given moment.
     *
     * @return array{\App\Models\User, \App\Models\User, Raffle}
     */
    private function companyWithRaffle(string $publishedAt): array
    {
        $company = Company::factory()->create();
        $owner = CompanyMember::factory()->owner()->for($company)->create()->user;
        $collaborator = CompanyMember::factory()->for($company)->create()->user;

        return [$owner, $collaborator, Raffle::factory()->active()->for($company)->create(['published_at' => Carbon::parse($publishedAt)])];
    }

    /**
     * Send the warnings with the action under test.
     */
    private function warn(): int
    {
        return app(WarnRafflesNearTheTimeCapAction::class)->handle();
    }
}
