<?php

namespace App\Providers;

use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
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
        $this->configureMail();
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
     * Make the e-mails read the values that people typed as plain text. The mail templates are Markdown, so a name such as "[pague aqui](https://golpe.example)"
     * would become a link, or an image that tracks the reader, inside a message that comes from the platform. With the secured encoding that the framework
     * offers, the characters that make a link out of a value are escaped when it is put in a template.
     *
     * @return void
     */
    protected function configureMail(): void
    {
        Markdown::withSecuredEncoding();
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
     * Limit how often a visitor can reserve numbers, open a purchase by its link and ask for the links of their
     * purchases. All are public, so the limit protects the reservation, which a person could use to hold numbers
     * of a raffle, the secret link, which cannot be guessed by trying many of them, and the e-mail address of
     * other people, which the recovery would otherwise let someone flood: it is limited by the address typed
     * as well as by the visitor, whether or not the address has purchases.
     *
     * @return void
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('reports', fn (Request $request): Limit => Limit::perHour(5)->by($request->ip()));
        RateLimiter::for('reservations', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('purchase-access', fn (Request $request): Limit => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('purchase-recovery', fn (Request $request): array => [
            Limit::perMinute(5)->by('ip:'.$request->ip()),
            Limit::perHour(3)->by('email:'.Str::lower(trim((string) $request->input('email')))),
        ]);
    }
}
