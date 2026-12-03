<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RatePreset extends Model
{
    protected $fillable = ['name', 'mode', 'is_default', 'config_json'];

    protected $casts = [
        'is_default' => 'boolean',
        'config_json' => 'array',
    ];
}
