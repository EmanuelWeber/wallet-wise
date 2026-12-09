<?php

namespace App\Models;

use App\Casts\DateOnly;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Movimentação entre duas contas do usuário. Não é receita nem despesa.
 *
 * @property CarbonImmutable $date
 */
class Transfer extends Model
{
    protected $fillable = ['from_account_id', 'to_account_id', 'amount', 'date', 'description', 'notes', 'invoice_month'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'date' => DateOnly::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fromAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'from_account_id');
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    public function scopeInMonth(Builder $query, CarbonImmutable $month): void
    {
        $query->whereBetween($query->qualifyColumn('date'), [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()]);
    }

    /** Transferências que entram ou saem da conta. */
    public function scopeTouching(Builder $query, int $accountId): void
    {
        $query->where(fn ($q) => $q->where('from_account_id', $accountId)->orWhere('to_account_id', $accountId));
    }
}
