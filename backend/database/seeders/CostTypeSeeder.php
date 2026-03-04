<?php

namespace Database\Seeders;

use App\Models\CostType;
use Illuminate\Database\Seeder;

class CostTypeSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['nome' => 'Alimentação', 'icon' => 'utensils', 'ordem' => 1],
            ['nome' => 'Saúde', 'icon' => 'heart', 'ordem' => 2],
            ['nome' => 'Investimento', 'icon' => 'trending-up', 'ordem' => 3],
            ['nome' => 'Transporte', 'icon' => 'car', 'ordem' => 4],
            ['nome' => 'Moradia', 'icon' => 'home', 'ordem' => 5],
            ['nome' => 'Lazer', 'icon' => 'palette', 'ordem' => 6],
            ['nome' => 'Educação', 'icon' => 'book-open', 'ordem' => 7],
            ['nome' => 'Compras', 'icon' => 'shopping-bag', 'ordem' => 8],
            ['nome' => 'Outros', 'icon' => 'circle', 'ordem' => 9],
        ];

        foreach ($defaults as $item) {
            $type = CostType::firstOrCreate(
                ['nome' => $item['nome']],
                ['icon' => $item['icon'], 'ordem' => $item['ordem']]
            );
            if (!$type->is_system) {
                $type->forceFill(['is_system' => true])->save();
            }
        }
    }
}
