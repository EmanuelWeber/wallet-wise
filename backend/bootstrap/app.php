<?php

use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->api(prepend: [ForceJsonResponse::class]);
        $middleware->throttleApi('api');
        // Atrás de um proxy/load balancer (ex.: Cloudflare, Nginx), defina TRUSTED_PROXIES.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES'));
        // API sem telas de login: visitantes não são redirecionados (respondem 401 em JSON).
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('recurrences:generate')->dailyAt('03:00');
        // Remove tokens de acesso expirados (ver SANCTUM_EXPIRATION).
        $schedule->command('sanctum:prune-expired --hours=24')->dailyAt('03:30');
        $schedule->command('auth:clear-resets')->dailyAt('03:45');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->create();
