<?php

namespace App\Enums;

enum AccountType: string
{
    case Cash = 'cash';
    case Checking = 'checking';
    case Savings = 'savings';
    case CreditCard = 'credit_card';
    case Other = 'other';
}
