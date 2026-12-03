<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobDetail extends Model
{
    protected $fillable = [
        'order_id', 'line_no', 'print_type', 'title', 'paper_size', 'paper_type',
        'quantity', 'color', 'banner_material', 'length_m', 'width_m',
        'finishing', 'machine', 'druk', 'notes',
    ];

    protected $casts = [
        'quantity' => 'float',
        'length_m' => 'float',
        'width_m' => 'float',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
