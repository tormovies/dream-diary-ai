<?php

namespace App\Providers;

use App\Console\Commands\AggregateDreamEntityDaily;
use App\Console\Commands\BackfillDreamInterpretationStats;
use App\Console\Commands\BlockIpCommand;
use App\Console\Commands\ImportRedirectsFromFile;
use App\Console\Commands\IndexDreamInterpretationEntities;
use App\Console\Commands\ListBlockedIpsCommand;
use App\Console\Commands\ScanInterpretationQualityIssues;
use App\Console\Commands\TestMailCommand;
use App\Console\Commands\UnblockIpCommand;
use Illuminate\Cache\RateLimiting\Limit;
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
        $this->app->bind(\App\Services\HasCountryLookup::class, \App\Services\GeoIpService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('global-ip', function (Request $request) {
            $key = 'gw:'.sha1((string) $request->ip());

            return Limit::perMinute(240)->by($key)->response(function () {
                return response()
                    ->view('errors.ratelimit', [], 429)
                    ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Retry-After' => '60']);
            });
        });

        RateLimiter::for('dream-analyzer', function (Request $request) {
            return Limit::perHour(10)->by('da:'.$request->ip())->response(function () {
                return response()
                    ->view('errors.ratelimit', [], 429)
                    ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Retry-After' => '3600']);
            });
        });

        $this->commands([
            ImportRedirectsFromFile::class,
            BackfillDreamInterpretationStats::class,
            ScanInterpretationQualityIssues::class,
            IndexDreamInterpretationEntities::class,
            AggregateDreamEntityDaily::class,
            TestMailCommand::class,
            BlockIpCommand::class,
            UnblockIpCommand::class,
            ListBlockedIpsCommand::class,
        ]);
    }
}
