<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos de terceiros: compras pagas pelo usuário para outra pessoa.
 * Afetam o saldo da conta e a fatura, mas ficam fora dos totais, metas e relatórios do usuário.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->boolean('third_party')->default(false)->after('paid');
            $table->string('third_party_name', 80)->nullable()->after('third_party');
            $table->boolean('reimbursed')->default(false)->after('third_party_name');
            $table->index(['user_id', 'third_party']);
        });

        Schema::table('recurrences', function (Blueprint $table) {
            $table->boolean('third_party')->default(false)->after('account_id');
            $table->string('third_party_name', 80)->nullable()->after('third_party');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'third_party']);
            $table->dropColumn(['third_party', 'third_party_name', 'reimbursed']);
        });

        Schema::table('recurrences', function (Blueprint $table) {
            $table->dropColumn(['third_party', 'third_party_name']);
        });
    }
};
