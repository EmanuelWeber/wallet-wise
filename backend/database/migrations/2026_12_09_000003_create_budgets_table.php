<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Planejamento por categoria e usuário: teto mensal de gasto e grupo da regra 50/30/20
 * (needs = necessidades, wants = desejos, savings = poupança/investimentos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->decimal('limit', 12, 2)->nullable();
            $table->string('group', 10)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'category_id']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->string('default_group', 10)->nullable()->after('kind');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('plan_needs_pct')->default(50);
            $table->unsignedTinyInteger('plan_wants_pct')->default(30);
            $table->unsignedTinyInteger('plan_savings_pct')->default(20);
            $table->unsignedTinyInteger('emergency_months')->default(6);
        });

        // Grupo padrão das categorias do sistema já cadastradas.
        $groups = [
            'needs' => ['Moradia', 'Alimentação', 'Saúde', 'Transporte', 'Educação'],
            'wants' => ['Lazer', 'Compras', 'Outros'],
            'savings' => ['Investimento'],
        ];
        foreach ($groups as $group => $names) {
            DB::table('categories')->whereNull('user_id')->whereIn('name', $names)->update(['default_group' => $group]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('budgets');
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('default_group'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['plan_needs_pct', 'plan_wants_pct', 'plan_savings_pct', 'emergency_months']));
    }
};
