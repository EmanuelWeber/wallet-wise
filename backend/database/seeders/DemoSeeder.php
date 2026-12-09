<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Usuário de demonstração para testar as telas localmente (NÃO roda no db:seed padrão).
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * Login: demo@walletwise.test / demo12345
 * Recriar do zero: rode de novo (apaga e recria o usuário demo).
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // A senha é pública (está neste arquivo): nunca criar esse usuário no servidor
        if (app()->isProduction()) {
            $this->command?->error('DemoSeeder não roda em produção.');

            return;
        }

        User::where('email', 'demo@walletwise.test')->first()?->delete();

        $user = User::create(['name' => 'Usuário Demo', 'email' => 'demo@walletwise.test', 'password' => Hash::make('demo12345')]);
        $today = CarbonImmutable::today();
        $cat = fn (string $name) => Category::query()->whereNull('user_id')->where('name', $name)->value('id');

        $bank = $user->accounts()->create(['name' => 'Nubank', 'institution' => 'Nubank', 'type' => 'checking', 'color' => '#7c3aed', 'initial_balance' => 2500]);
        $other = $user->accounts()->create(['name' => 'Itaú', 'institution' => 'Itaú', 'type' => 'checking', 'color' => '#ea580c', 'initial_balance' => 800]);
        $piggy = $user->accounts()->create(['name' => 'Cofrinho Inter (CDB)', 'institution' => 'Inter', 'type' => 'investment', 'color' => '#ca8a04', 'initial_balance' => 6000]);
        $card = $user->accounts()->create(['name' => 'Cartão Nubank', 'institution' => 'Nubank', 'type' => 'credit_card', 'color' => '#db2777', 'closing_day' => 3, 'due_day' => 10, 'credit_limit' => 5000]);

        // 4 meses de histórico + mês atual
        for ($i = 3; $i >= 0; $i--) {
            $m = $today->subMonthsNoOverflow($i)->startOfMonth();
            $past = $i > 0;
            $tx = function (array $data) use ($user, $past, $today) {
                $paid = $past || CarbonImmutable::parse($data['date'])->lte($today);
                unset($data['day']);

                return $user->transactions()->create($data + ['paid' => $paid]);
            };
            $d = fn (int $day) => $m->setDay(min($day, $m->daysInMonth))->toDateString();

            $tx(['kind' => 'income', 'description' => 'Salário', 'amount' => 7200, 'date' => $d(5), 'day' => 5, 'account_id' => $bank->id, 'category_id' => $cat('Salário')]);
            $tx(['kind' => 'expense', 'description' => 'Aluguel', 'amount' => 2100, 'date' => $d(8), 'day' => 8, 'account_id' => $bank->id, 'category_id' => $cat('Moradia')]);
            $tx(['kind' => 'expense', 'description' => 'Conta de luz', 'amount' => 180 + $i * 12, 'date' => $d(15), 'day' => 15, 'account_id' => $other->id, 'category_id' => $cat('Moradia')]);
            $tx(['kind' => 'expense', 'description' => 'Mercado', 'amount' => 950 + ($i === 0 ? 420 : $i * 30), 'date' => $d(12), 'day' => 12, 'account_id' => $card->id, 'category_id' => $cat('Alimentação')]);
            $tx(['kind' => 'expense', 'description' => 'Restaurantes', 'amount' => 320, 'date' => $d(20), 'day' => 20, 'account_id' => $card->id, 'category_id' => $cat('Lazer')]);
            $tx(['kind' => 'expense', 'description' => 'Combustível', 'amount' => 260, 'date' => $d(18), 'day' => 18, 'account_id' => $card->id, 'category_id' => $cat('Transporte')]);

            // guardar no cofrinho todo mês
            if ($past || $m->setDay(6)->lte($today)) {
                $user->transfers()->create(['from_account_id' => $bank->id, 'to_account_id' => $piggy->id, 'amount' => 800, 'date' => $d(6), 'description' => 'Guardar no cofrinho']);
            }
        }

        // compra parcelada em 10x no cartão (começou há 2 meses)
        $group = (string) Str::uuid();
        for ($n = 1; $n <= 10; $n++) {
            $date = $today->subMonthsNoOverflow(2)->addMonthsNoOverflow($n - 1)->setDay(14);
            $user->transactions()->create([
                'kind' => 'expense', 'description' => 'Notebook', 'amount' => 389.9, 'date' => $date->toDateString(),
                'account_id' => $card->id, 'category_id' => $cat('Compras') ?? $cat('Outros'), 'paid' => $date->lte($today),
                'installment_group' => $group, 'installment_number' => $n, 'installment_total' => 10,
            ]);
        }

        // teto de gastos
        if ($food = $cat('Alimentação')) {
            $user->budgets()->create(['category_id' => $food, 'limit' => 1200]);
        }
        if ($fun = $cat('Lazer')) {
            $user->budgets()->create(['category_id' => $fun, 'limit' => 400]);
        }
    }
}
