<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\ApiTestCase;

class AuthTest extends ApiTestCase
{
    public function test_register_returns_token_and_creates_default_wallet(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'segredo123',
            'password_confirmation' => 'segredo123',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']])
            ->assertJsonPath('user.email', 'ana@example.com');

        $user = User::firstWhere('email', 'ana@example.com');
        $this->assertSame(['Carteira'], $user->accounts()->pluck('name')->all());

        $this->withToken($response->json('token'))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'ana@example.com');
    }

    public function test_login_with_wrong_password_fails(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'errada'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_login_and_logout_revokes_token(): void
    {
        $user = User::factory()->create(); // senha padrão da factory: "password"

        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->json('token');

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_protected_routes_require_token_and_answer_json_without_accept_header(): void
    {
        $this->get('/api/v1/transactions')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json');
    }
}
