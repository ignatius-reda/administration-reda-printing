<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'job_no', 'customer_id', 'customer_name', 'customer_phone', 'segment',
        'title', 'order_type', 'received_by', 'entry_date', 'deadline',
        'priority', 'production_status', 'subtotal', 'extra_cost', 'discount',
        'ppn_percent', 'total', 'paid', 'remaining', 'material_cost', 'other_cost',
        'margin', 'invoice_date', 'due_date', 'print_completed_date',
        'quantity_count', 'quantity_unit', 'calculation_json',
        'spk_pdf_path', 'invoice_pdf_path', 'notes',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'deadline' => 'date',
        'invoice_date' => 'date',
        'due_date' => 'date',
        'print_completed_date' => 'date',
        'calculation_json' => 'array',
        'ppn_percent' => 'float',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(JobDetail::class)->orderBy('line_no');
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('line_no');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function financeEntries(): HasMany
    {
        return $this->hasMany(FinanceEntry::class);
    }
}
