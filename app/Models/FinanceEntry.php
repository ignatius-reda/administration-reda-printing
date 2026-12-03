<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceEntry extends Model
{
    protected $fillable = [
        'entry_uuid', 'kind', 'entry_date', 'account_id', 'target_account_id',
        'order_id', 'employee_id', 'loan_id', 'description', 'category',
        'supplier', 'amount', 'principal', 'interest', 'fee',
        'salary_base', 'salary_extra', 'salary_deduction', 'period_from',
        'period_to', 'next_due_date', 'adjust_actual', 'adjust_before',
        'adjust_delta', 'items_json', 'evidence_path', 'notes', 'is_active',
        'revision', 'request_id', 'last_reason', 'actor_name',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'period_from' => 'date',
        'period_to' => 'date',
        'next_due_date' => 'date',
        'items_json' => 'array',
        'is_active' => 'boolean',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'account_id');
    }

    public function targetAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'target_account_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
