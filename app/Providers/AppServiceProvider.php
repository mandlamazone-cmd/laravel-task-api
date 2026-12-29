<?php

namespace App\Providers;

use App\Support\DocumentErrorCodes;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->configureRateLimits();

        Scramble::configure()->withDocumentTransformers([
            fn (OpenApi $openApi) => $openApi->secure(SecurityScheme::http('bearer')),
            new DocumentErrorCodes,
        ]);
    }

    private function configureRateLimits(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)
            ->by($request->user()?->id ?: $request->ip()));

        // One limit stops guessing at one account, the other stops trying one password on many.
        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->by('account|'.$request->string('email')->lower().'|'.$request->ip()),
            Limit::perMinute(30)->by('address|'.$request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perHour(20)->by($request->ip()));
    }
}
