<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    protected $fillable = [
        'order_id', 'line_no', 'item_type', 'description', 'qty', 'unit',
        'unit_price', 'subtotal', 'folds', 'calc_mode', 'components_json',
        'fixed_cost', 'formula_text',
    ];

    protected $casts = [
        'qty' => 'float',
        'unit_price' => 'float',
        'components_json' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
