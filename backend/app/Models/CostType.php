<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CostType extends Model
{
    protected $fillable = ['nome', 'icon', 'ordem'];

    protected $casts = [
        'is_system' => 'boolean',
    ];

    public function costs(): HasMany
    {
        return $this->hasMany(Cost::class);
    }
}
