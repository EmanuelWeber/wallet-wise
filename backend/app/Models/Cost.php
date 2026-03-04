<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cost extends Model
{
    protected $fillable = ['nome', 'valor', 'cost_type_id'];

    protected $casts = [
        'valor' => 'decimal:2',
    ];

    public function costType(): BelongsTo
    {
        return $this->belongsTo(CostType::class);
    }
}
