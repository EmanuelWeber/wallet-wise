<?php

namespace App\Enums;

/** Grupos da regra 50/30/20. */
enum BudgetGroup: string
{
    case Needs = 'needs';     // necessidades: moradia, mercado, saúde, transporte...
    case Wants = 'wants';     // desejos: lazer, compras, restaurantes...
    case Savings = 'savings'; // poupança e investimentos

    public function label(): string
    {
        return match ($this) {
            self::Needs => 'Necessidades',
            self::Wants => 'Desejos',
            self::Savings => 'Poupança e investimentos',
        };
    }
}
