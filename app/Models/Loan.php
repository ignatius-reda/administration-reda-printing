<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Loan extends Model
{
    protected $fillable = [
        'name', 'lender', 'opening_balance', 'installment',
        'next_due_date', 'notes', 'is_active', 'revision', 'last_reason',
    ];

    protected $casts = [
        'next_due_date' => 'date',
        'is_active' => 'boolean',
    ];
}
