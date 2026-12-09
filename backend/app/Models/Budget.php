<?php

namespace App\Models;

use App\Enums\BudgetGroup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Teto mensal e grupo (50/30/20) de uma categoria para um usuário. */
class Budget extends Model
{
    protected $fillable = ['category_id', 'limit', 'group'];

    protected function casts(): array
    {
        return [
            'limit' => 'decimal:2',
            'group' => BudgetGroup::class,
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
}
