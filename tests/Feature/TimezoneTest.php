<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TimezoneTest extends TestCase
{
    use RefreshDatabase;

    public function testApplicationRunsOnBrazilianTime(): void
    {
        $this->assertSame('America/Recife', config('app.timezone'));
        $this->assertSame('America/Recife', date_default_timezone_get());
    }

    public function testDatabaseStoresTimestampsOnTheSameClockAsTheApplication(): void
    {
        $user = User::factory()->create();

        $storedEpoch = DB::table('users')
            ->where('id', $user->id)
            ->value(DB::raw('UNIX_TIMESTAMP(created_at)'));

        $this->assertSame($user->created_at->getTimestamp(), (int) $storedEpoch);
    }
}
