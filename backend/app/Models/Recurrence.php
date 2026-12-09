<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\Frequency;
use App\Enums\TransactionKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recurrence extends Model
{
    protected $fillable = [
        'kind', 'description', 'amount', 'category_id', 'account_id', 'third_party', 'third_party_name',
        'frequency', 'start_date', 'end_date', 'generated_until',
    ];

    protected function casts(): array
    {
        return [
            'kind' => TransactionKind::class,
            'frequency' => Frequency::class,
            'amount' => 'decimal:2',
            'start_date' => DateOnly::class,
            'end_date' => DateOnly::class,
            'generated_until' => DateOnly::class,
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

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
