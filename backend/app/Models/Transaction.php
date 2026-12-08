<?php

namespace App\Models;

use App\Enums\TransactionKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    protected $fillable = [
        'kind', 'description', 'amount', 'date', 'category_id', 'account_id', 'paid', 'notes',
        'recurrence_id', 'installment_group', 'installment_number', 'installment_total',
    ];

    protected function casts(): array
    {
        return [
            'kind' => TransactionKind::class,
            'amount' => 'decimal:2',
            'date' => 'immutable_date',
            'paid' => 'boolean',
            'installment_number' => 'integer',
            'installment_total' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function recurrence(): BelongsTo
    {
        return $this->belongsTo(Recurrence::class);
    }

    /** Lançamentos do mês (YYYY-MM). */
    public function scopeInMonth(Builder $query, CarbonImmutable $month): Builder
    {
        return $query->whereBetween('date', [
            $month->startOfMonth()->toDateString(),
            $month->endOfMonth()->toDateString(),
        ]);
    }
}
