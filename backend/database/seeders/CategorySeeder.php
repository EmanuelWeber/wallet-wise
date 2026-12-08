<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Categorias padrão do sistema (user_id = null). Os ícones são nomes do Lucide
     * e precisam estar registrados em frontend/src/app/app.icons.ts.
     */
    public const DEFAULTS = [
        ['kind' => 'expense', 'name' => 'Alimentação', 'icon' => 'utensils', 'color' => '#f97316'],
        ['kind' => 'expense', 'name' => 'Saúde', 'icon' => 'heart', 'color' => '#ef4444'],
        ['kind' => 'expense', 'name' => 'Investimento', 'icon' => 'trending-up', 'color' => '#10b981'],
        ['kind' => 'expense', 'name' => 'Transporte', 'icon' => 'car', 'color' => '#3b82f6'],
        ['kind' => 'expense', 'name' => 'Moradia', 'icon' => 'house', 'color' => '#8b5cf6'],
        ['kind' => 'expense', 'name' => 'Lazer', 'icon' => 'palette', 'color' => '#ec4899'],
        ['kind' => 'expense', 'name' => 'Educação', 'icon' => 'book-open', 'color' => '#0ea5e9'],
        ['kind' => 'expense', 'name' => 'Compras', 'icon' => 'shopping-bag', 'color' => '#eab308'],
        ['kind' => 'expense', 'name' => 'Outros', 'icon' => 'circle', 'color' => '#6b7280'],
        ['kind' => 'income', 'name' => 'Salário', 'icon' => 'briefcase', 'color' => '#16a34a'],
        ['kind' => 'income', 'name' => 'Freelance', 'icon' => 'laptop', 'color' => '#0d9488'],
        ['kind' => 'income', 'name' => 'Rendimentos', 'icon' => 'piggy-bank', 'color' => '#65a30d'],
        ['kind' => 'income', 'name' => 'Outras receitas', 'icon' => 'circle-dollar-sign', 'color' => '#6b7280'],
    ];

    public function run(): void
    {
        foreach (self::DEFAULTS as $order => $item) {
            Category::query()->updateOrCreate(
                ['user_id' => null, 'kind' => $item['kind'], 'name' => $item['name']],
                ['icon' => $item['icon'], 'color' => $item['color'], 'sort_order' => $order + 1],
            );
        }
    }
}
