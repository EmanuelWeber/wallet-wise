<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Movimentações entre contas do próprio usuário (ex.: conta corrente → cofrinho/CDB,
 * pagamento de fatura do cartão). Não são receita nem despesa: só mudam o saldo das contas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('to_account_id')->constrained('accounts')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('date');
            $table->string('description', 120)->nullable();
            $table->text('notes')->nullable();
            // Pagamento de fatura: mês de vencimento da fatura paga (YYYY-MM)
            $table->string('invoice_month', 7)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'date']);
            $table->index(['to_account_id', 'invoice_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfers');
    }
};
