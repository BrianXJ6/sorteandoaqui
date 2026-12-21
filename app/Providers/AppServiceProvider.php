<?php

namespace App\Providers;

use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureModels();
        $this->configureUrls();
        $this->configureRouteBindings();
        $this->configureRateLimiting();
    }

    /**
     * Configure default behaviors for production-ready applications.
     *
     * @return void
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(
            fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Make Eloquent fail loudly outside production (lazy loading, discarded
     * and missing attributes).
     *
     * @return void
     */
    protected function configureModels(): void
    {
        Model::shouldBeStrict(!app()->isProduction());
    }

    /**
     * Force HTTPS URLs in production.
     *
     * @return void
     */
    protected function configureUrls(): void
    {
        URL::forceHttps(app()->isProduction());
    }

    /**
     * Resolve the company route parameter only among the signed-in user's own
     * companies, so someone who is not a member gets a 404 that does not
     * reveal whether the company exists.
     *
     * @return void
     */
    protected function configureRouteBindings(): void
    {
        Route::bind('company', function (string $slug): Company {
            return request()->user()->companies()->where('slug', $slug)->firstOrFail();
        });
    }

    /**
     * Limit how often a visitor can reserve numbers and open a purchase by its link. Both are public, so the
     * limit protects the reservation, which a person could use to hold numbers of a raffle, and the secret
     * link, which cannot be guessed by trying many of them.
     *
     * @return void
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('reservations', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('purchase-access', fn (Request $request): Limit => Limit::perMinute(60)->by($request->ip()));
    }
}
