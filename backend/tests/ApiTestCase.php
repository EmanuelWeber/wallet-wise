<?php

namespace Tests;

use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = CategorySeeder::class;

    protected function signIn(?User $user = null): User
    {
        $user ??= User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    protected function accountFor(User $user): Account
    {
        return Account::factory()->for($user)->create();
    }

    protected function systemCategory(string $name): Category
    {
        return Category::query()->whereNull('user_id')->where('name', $name)->firstOrFail();
    }
}
