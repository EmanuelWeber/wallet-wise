<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            // Saldo no momento em que a conta foi cadastrada no app (pode ser negativo, ex.: cheque especial).
            $table->decimal('initial_balance', 12, 2)->default(0)->after('type');
            $table->string('institution', 60)->nullable()->after('name'); // banco/corretora
            $table->string('color', 9)->nullable()->after('institution');
            // Entra no "patrimônio total"? (ex.: desmarcar conta de terceiros)
            $table->boolean('include_in_total')->default(true)->after('initial_balance');
            $table->decimal('credit_limit', 12, 2)->nullable()->after('due_day'); // cartão
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['initial_balance', 'institution', 'color', 'include_in_total', 'credit_limit']);
        });
    }
};
