<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quote extends Model
{
    protected $fillable = [
        'mode', 'job_name', 'customer_name', 'phone', 'unit', 'oplah',
        'payload_json', 'result_json', 'total_cost', 'total_price', 'unit_price',
    ];

    protected $casts = [
        'payload_json' => 'array',
        'result_json' => 'array',
        'unit_price' => 'float',
    ];
}
