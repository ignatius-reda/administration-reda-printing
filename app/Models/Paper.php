<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Paper extends Model
{
    protected $fillable = ['name', 'length_cm', 'width_cm', 'gsm', 'price_per_kg'];

    protected $casts = [
        'length_cm' => 'float',
        'width_cm' => 'float',
        'gsm' => 'float',
    ];
}
