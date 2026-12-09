<?php

namespace App\Enums;

enum AccountType: string
{
    case Cash = 'cash';
    case Checking = 'checking';
    case Savings = 'savings';
    /** Cofrinho, CDB, Tesouro, corretora... */
    case Investment = 'investment';
    case CreditCard = 'credit_card';
    case Other = 'other';
}
