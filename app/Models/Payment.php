<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'payment_uuid', 'order_id', 'account_id', 'payment_date', 'amount',
        'method', 'notes', 'request_id', 'revision', 'is_active',
        'last_reason', 'created_by',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'account_id');
    }
}
