<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->word(),
            'icon' => 'tag',
            'color' => '#6b7280',
            'kind' => 'expense',
            'sort_order' => 100,
        ];
    }

    public function system(): static
    {
        return $this->state(['user_id' => null]);
    }

    public function income(): static
    {
        return $this->state(['kind' => 'income']);
    }
}
