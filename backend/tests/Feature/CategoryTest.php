<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Tests\ApiTestCase;

class CategoryTest extends ApiTestCase
{
    public function test_lists_system_and_own_categories_only(): void
    {
        $user = $this->signIn();
        Category::factory()->for($user)->create(['name' => 'Pets']);
        Category::factory()->for(User::factory())->create(['name' => 'De outro']);

        $names = collect($this->getJson('/api/v1/categories?kind=expense')->assertOk()->json('data'))->pluck('name');

        $this->assertContains('Pets', $names);
        $this->assertContains('Alimentação', $names);
        $this->assertNotContains('De outro', $names);
        $this->assertNotContains('Salário', $names);
    }

    public function test_system_categories_cannot_be_changed(): void
    {
        $this->signIn();
        $food = $this->systemCategory('Alimentação');

        $this->patchJson("/api/v1/categories/{$food->id}", ['name' => 'X'])->assertForbidden();
        $this->deleteJson("/api/v1/categories/{$food->id}")->assertForbidden();
    }

    public function test_create_update_delete_own_category(): void
    {
        $this->signIn();

        $id = $this->postJson('/api/v1/categories', ['name' => 'Pets', 'kind' => 'expense', 'icon' => 'tag', 'color' => '#123abc'])
            ->assertCreated()
            ->assertJsonPath('data.is_system', false)
            ->json('data.id');

        $this->patchJson("/api/v1/categories/{$id}", ['name' => 'Pets e vet'])->assertOk()->assertJsonPath('data.name', 'Pets e vet');
        $this->patchJson("/api/v1/categories/{$id}", ['kind' => 'income'])->assertUnprocessable();
        $this->deleteJson("/api/v1/categories/{$id}")->assertNoContent();
    }
}
