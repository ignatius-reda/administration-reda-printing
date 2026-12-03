<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceAccount extends Model
{
    protected $fillable = [
        'code', 'name', 'opening_balance', 'is_active',
        'revision', 'last_reason', 'balance_check_json',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'balance_check_json' => 'array',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(FinanceEntry::class, 'account_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'account_id');
    }
}
