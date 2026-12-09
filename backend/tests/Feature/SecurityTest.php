<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\ApiTestCase;

class SecurityTest extends ApiTestCase
{
    public function test_weak_passwords_are_rejected_with_portuguese_messages(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'A senha deve conter pelo menos um número.');

        $this->postJson('/api/v1/auth/register', ['name' => 'Ana'])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'O campo e-mail é obrigatório.');
    }

    public function test_forgot_password_does_not_reveal_if_email_exists(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'real@example.com']);

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'real@example.com'])->assertOk()->json('message');
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk()->json('message');

        $this->assertSame($known, $unknown);
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user) {
            $url = $n->toMail($user)->actionUrl;

            return str_starts_with($url, 'http://localhost:4200/reset-password?token=');
        });
    }

    public function test_reset_password_changes_it_and_revokes_all_tokens(): void
    {
        $user = User::factory()->create(['email' => 'real@example.com']);
        $user->createToken('old');
        $token = Password::createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'invalido', 'email' => 'real@example.com', 'password' => 'novaSenha123', 'password_confirmation' => 'novaSenha123',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token, 'email' => 'real@example.com', 'password' => 'novaSenha123', 'password_confirmation' => 'novaSenha123',
        ])->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->postJson('/api/v1/auth/login', ['email' => 'real@example.com', 'password' => 'novaSenha123'])->assertOk();
    }

    public function test_change_password_requires_current_and_keeps_only_this_session(): void
    {
        $user = User::factory()->create();
        $user->createToken('other-device');
        $current = $user->createToken('this-device')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$current];

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'errada', 'password' => 'novaSenha123', 'password_confirmation' => 'novaSenha123',
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'password', 'password' => 'novaSenha123', 'password_confirmation' => 'novaSenha123',
        ], $headers)->assertOk();

        $this->assertSame(['this-device'], $user->tokens()->pluck('name')->all());
    }

    public function test_tokens_expire(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('api')->plainTextToken;

        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$token])->assertOk();

        $this->travel(31)->days();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }

    public function test_logout_all_revokes_every_token(): void
    {
        $user = User::factory()->create();
        $user->createToken('a');
        $token = $user->createToken('b')->plainTextToken;

        $this->postJson('/api/v1/auth/logout-all', [], ['Authorization' => 'Bearer '.$token])->assertNoContent();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_responses_carry_security_headers(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
    }
}
