<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_whoami', fn (Request $request) => response()->json(['ip' => $request->ip(), 'secure' => $request->isSecure()]));
    }

    /**
     * Ask who the application thinks is calling, as a request that comes from the proxy at 10.0.0.5 on behalf of the visitor at 203.0.113.9.
     *
     * @return array{ip: string, secure: bool}
     */
    private function askThroughTheProxy(): array
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https'])
            ->get('/_whoami')
            ->assertOk()
            ->json();
    }

    public function testTheListComesFromTheEnvironmentAndAnEmptyValueMeansNobody(): void
    {
        $read = fn () => (require config_path('trustedproxy.php'))['proxies'];

        try {
            putenv('TRUSTED_PROXIES=10.0.0.5,10.0.0.6');
            $this->assertSame('10.0.0.5,10.0.0.6', $read());

            putenv('TRUSTED_PROXIES=');
            $this->assertNull($read());
        } finally {
            putenv('TRUSTED_PROXIES');
        }

        $this->assertNull($read());
    }

    public function testNothingIsTrustedByDefaultSoAForgedHeaderChangesNothing(): void
    {
        $this->assertNull(config('trustedproxy.proxies'));

        $this->assertSame(['ip' => '10.0.0.5', 'secure' => false], $this->askThroughTheProxy());
    }

    public function testBehindATrustedProxyTheVisitorIsTheOneWhoMadeTheRequest(): void
    {
        config(['trustedproxy.proxies' => '10.0.0.5']);

        $this->assertSame(['ip' => '203.0.113.9', 'secure' => true], $this->askThroughTheProxy());
    }

    public function testAListOfProxiesSeparatedByCommasIsAccepted(): void
    {
        config(['trustedproxy.proxies' => '192.168.1.1, 10.0.0.5']);

        $this->assertSame('203.0.113.9', $this->askThroughTheProxy()['ip']);
    }

    public function testAnotherAddressDoesNotGetToSpeakForTheVisitor(): void
    {
        config(['trustedproxy.proxies' => '192.168.1.1']);

        $this->assertSame(['ip' => '10.0.0.5', 'secure' => false], $this->askThroughTheProxy());
    }

    public function testAStarTrustsWhoeverConnects(): void
    {
        config(['trustedproxy.proxies' => '*']);

        $this->assertSame('203.0.113.9', $this->askThroughTheProxy()['ip']);
    }

    public function testTheLimitsByAddressSeeTheVisitorAndNotTheProxy(): void
    {
        config(['trustedproxy.proxies' => '10.0.0.5']);
        Route::get('/_limited', fn () => 'ok')->middleware('throttle:2,1');

        $fromVisitor = fn (string $visitor) => $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->withHeaders(['X-Forwarded-For' => $visitor])->get('/_limited');

        $fromVisitor('203.0.113.9')->assertOk();
        $fromVisitor('203.0.113.9')->assertOk();
        $fromVisitor('203.0.113.9')->assertStatus(429);
        $fromVisitor('198.51.100.7')->assertOk();
    }
}
