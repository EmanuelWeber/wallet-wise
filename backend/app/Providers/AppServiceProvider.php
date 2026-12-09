<?php

namespace App\Providers;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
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
        // Nunca expor stack traces em produção, mesmo se o .env vier com APP_DEBUG=true.
        if ($this->app->isProduction() && config('app.debug')) {
            config(['app.debug' => false]);
            Log::warning('APP_DEBUG=true em produção foi ignorado. Corrija o .env.');
        }

        // Resources sempre embrulhados em "data" (padrão do Laravel, explícito para o contrato da API)
        JsonResource::wrap('data');

        $this->configureRateLimiting();
        $this->configurePasswords();

        // Documentação OpenAPI (/docs/api): todas as rotas usam token Bearer do Sanctum
        Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi) {
            $openApi->secure(SecurityScheme::http('bearer'));
        });
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        // login/cadastro: limita tentativas por e-mail + IP (força bruta) e por IP (varredura de e-mails)
        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(10)->by(strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by('ip:'.$request->ip()),
        ]);

        // "esqueci minha senha": poucos envios por e-mail e por IP
        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perHour(5)->by(strtolower((string) $request->input('email'))),
            Limit::perHour(20)->by('ip:'.$request->ip()),
        ]);

        // importação de planilhas é pesada
        RateLimiter::for('imports', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));
    }

    private function configurePasswords(): void
    {
        // Regra única de senha (cadastro, troca e redefinição).
        Password::defaults(function () {
            $rule = Password::min(8)->max(128)->letters()->numbers();

            // Em produção, recusa senhas que já vazaram (consulta anônima k-anonymity ao Have I Been Pwned).
            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        // O link de redefinição aponta para a tela do frontend.
        ResetPassword::createUrlUsing(function ($user, string $token) {
            $base = rtrim((string) config('app.frontend_url'), '/');

            return $base.'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->getEmailForPasswordReset()]);
        });
    }
}
