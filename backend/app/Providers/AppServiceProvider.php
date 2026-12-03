<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        JsonResource::withoutWrapping();

        // Non-UUID IDs 404 at the router instead of reaching PostgreSQL's uuid parser.
        $uuid = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}';
        Route::patterns(array_fill_keys(
            ['provider', 'service', 'submission', 'document', 'serviceRequest', 'quote', 'booking', 'changeRequest', 'dispute', 'report', 'user'],
            $uuid,
        ));

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        $byIdentifier = fn (Request $request) => mb_strtolower(trim((string) ($request->input('login') ?? $request->input('email') ?? '')));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.$byIdentifier($request).'|'.$request->ip()),
            Limit::perMinute(20)->by('login-ip:'.$request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)->by('register:'.$request->ip()));

        RateLimiter::for('recovery', fn (Request $request) => [
            Limit::perHour(5)->by('recovery:'.$byIdentifier($request)),
            Limit::perHour(20)->by('recovery-ip:'.$request->ip()),
        ]);

        RateLimiter::for('otp', fn (Request $request) => [
            Limit::perMinute(1)->by('otp-send:'.$request->user()?->id),
            Limit::perHour(6)->by('otp-send-hour:'.$request->user()?->id),
        ]);

        RateLimiter::for('mfa', fn (Request $request) => Limit::perMinute(5)->by('mfa:'.$request->user()?->id));

        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(60)->by('search:'.$request->ip()));

        RateLimiter::for('mutations', fn (Request $request) => Limit::perMinute(30)->by('mutate:'.($request->user()?->id ?? $request->ip())));

        RateLimiter::for('uploads', fn (Request $request) => Limit::perHour(30)->by('upload:'.$request->user()?->id));
    }
}
