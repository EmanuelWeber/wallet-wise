<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\TransactionKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    protected $fillable = [
        'kind', 'description', 'amount', 'date', 'category_id', 'account_id', 'paid', 'notes',
        'third_party', 'third_party_name', 'reimbursed',
        'recurrence_id', 'installment_group', 'installment_number', 'installment_total',
    ];

    protected function casts(): array
    {
        return [
            'kind' => TransactionKind::class,
            'amount' => 'decimal:2',
            'date' => DateOnly::class,
            'paid' => 'boolean',
            'third_party' => 'boolean',
            'reimbursed' => 'boolean',
            'installment_number' => 'integer',
            'installment_total' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // receita nunca é "de terceiro"; desligando o switch, limpa nome e reembolso
        static::saving(function (Transaction $t) {
            if ($t->kind === TransactionKind::Income) {
                $t->third_party = false;
            }
            if (! $t->third_party) {
                $t->third_party_name = null;
                $t->reimbursed = false;
            } elseif ($t->third_party_name !== null) {
                $t->third_party_name = trim($t->third_party_name) ?: null;
            }
        });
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

    /** Só os gastos do próprio usuário (sem gastos de terceiros). */
    public function scopePersonal(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('third_party'), false);
    }

    /** Lançamentos do mês (YYYY-MM). */
    public function scopeInMonth(Builder $query, CarbonImmutable $month): Builder
    {
        return $query->whereBetween($query->qualifyColumn('date'), [
            $month->startOfMonth()->toDateString(),
            $month->endOfMonth()->toDateString(),
        ]);
    }
}
